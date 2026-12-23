<?php

namespace App\Http\Controllers\Admin;

use App\Admin\RecordStore;
use App\Admin\Resources;
use App\Http\Controllers\Controller;
use App\Models\AudioFile;
use App\Models\ContentTranslation;
use App\Models\ContentVersion;
use App\Models\ExampleSentence;
use App\Models\Word;
use App\Services\Audit;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class RecordController extends Controller
{
    public function __construct(private RecordStore $store) {}

    private function open(Request $r, string $key): array
    {
        $def = Resources::get($key);
        abort_unless($r->user()->hasPermission($def['permission']), 403, 'You do not have permission for this.');

        return $def;
    }

    /** Lists, forms and choices for the admin website, limited to what this person may manage. */
    public function schema(Request $r): JsonResponse
    {
        $field = fn ($f) => ['name' => $f[0], 'type' => $f[1], 'required' => in_array('required', is_array($f[2]) ? $f[2] : explode('|', $f[2]), true)] + ($f[3] ?? []);

        return response()->json(['locales' => config('cmbd.locales'), 'resources' => collect(Resources::all())->filter(fn ($d) => $r->user()->hasPermission($d['permission']))->map(fn ($d) => [
            'group' => $d['group'], 'title' => $d['title'], 'columns' => $d['columns'], 'content' => $d['content'] ?? false, 'upload' => ($d['create'] ?? '') === 'upload',
            'fields' => array_map($field, $d['fields']), 'text' => $d['text'] ?? (object) [], 'nested' => array_map(fn ($c) => array_map($field, $c), $d['nested'] ?? []) ?: (object) [],
        ])]);
    }

    public function index(Request $r, string $key): JsonResponse
    {
        $def = $this->open($r, $key);
        $q = $def['model']::query();
        if ($r->filled('q') && $def['search']) {
            $like = '%'.addcslashes($r->string('q')->trim()->toString(), '%_\\').'%';
            $q->where(function ($x) use ($def, $like) {
                foreach ($def['search'] as $c) {
                    $x->orWhere($c, 'like', $like);
                }
            });
        }
        $names = array_column($def['fields'], 0);
        foreach (['level_id', 'status', 'type', 'kind', 'skill', 'course_id'] as $f) {
            if ($r->filled($f) && (in_array($f, $names, true) || ($f === 'status' && ($def['content'] ?? false)))) {
                $q->where($f, $r->input($f));
            }
        }
        if (($def['content'] ?? false) && $r->filled('reviewed')) {
            $r->boolean('reviewed') ? $q->whereNotNull('human_verified_at') : $q->whereNull('human_verified_at');
        }
        $p = $q->orderBy('id', $r->input('dir') === 'desc' ? 'desc' : 'asc')->paginate(min(100, $r->integer('per_page', 25)));

        return response()->json([
            'data' => $p->getCollection()->map(fn ($m) => ['id' => $m->id, 'reviewed' => ($def['content'] ?? false) ? $m->human_verified_at !== null : null] + collect($def['columns'])->mapWithKeys(fn ($c) => [$c => $m->getAttribute($c)])->all()),
            'meta' => ['page' => $p->currentPage(), 'pages' => $p->lastPage(), 'total' => $p->total()],
        ]);
    }

    /** Short list for pick boxes. */
    public function options(Request $r, string $key): JsonResponse
    {
        $def = Resources::get($key);
        $q = $def['model']::query()->orderBy('id');
        if ($r->filled('q')) {
            $q->where($def['title'], 'like', '%'.addcslashes($r->input('q'), '%_\\').'%');
        }

        return response()->json(['data' => $q->limit(300)->get(['id', $def['title']])->map(fn ($m) => ['id' => $m->id, 'label' => $m->{$def['title']} ?? '#'.$m->id])]);
    }

    public function show(Request $r, string $key, int $id): JsonResponse
    {
        $def = $this->open($r, $key);
        $m = $this->store->find($key, $id);
        $content = $def['content'] ?? false;

        return response()->json(['data' => $this->store->read($key, $m), 'state' => $content ? [
            'status' => $m->status, 'version' => $m->version, 'reviewed_at' => $m->human_verified_at, 'next' => $this->store->nextSteps($m, $r->user()),
            'versions' => $m->versions()->with('user:id,name')->latest('version')->limit(20)->get()->map(fn ($v) => ['version' => $v->version, 'by' => $v->user?->name, 'at' => $v->created_at]),
            'reviews' => $m->reviews()->with('reviewer:id,name')->latest('id')->limit(20)->get()->map(fn ($v) => ['from' => $v->from_status, 'to' => $v->to_status, 'note' => $v->note, 'by' => $v->reviewer?->name, 'at' => $v->created_at]),
        ] : null, 'preview' => $m instanceof AudioFile ? $m->present() : null]);
    }

    public function save(Request $r, string $key, ?int $id = null): JsonResponse
    {
        $def = $this->open($r, $key);
        abort_if(! $id && isset($def['create']), 422, 'Upload a file instead.');
        $m = $this->store->save($key, $r->all(), $id, $r->user()->hasPermission('content.publish'));

        return response()->json(['id' => $m->id], $id ? 200 : 201);
    }

    public function destroy(Request $r, string $key, int $id): JsonResponse
    {
        $this->open($r, $key);
        $m = $this->store->find($key, $id);
        abort_if(($m->status ?? '') === 'published', 422, 'Archive it first.');
        try {
            $m->delete();
        } catch (QueryException) {
            abort(409, 'Other records still use this, so it cannot be deleted. Archive it instead.');
        }
        if ($m instanceof AudioFile) {
            Storage::disk($m->disk)->delete($m->path);
        }
        if (method_exists($m, 'translations')) {
            ContentTranslation::where(['translatable_type' => $m->getMorphClass(), 'translatable_id' => $id])->delete();
        }
        Audit::log('content.deleted', $m, ['type' => $key]);

        return response()->json(['ok' => true]);
    }

    /** One status step, or "verify", for one or many records. */
    public function transition(Request $r, string $key): JsonResponse
    {
        $def = $this->open($r, $key);
        abort_unless($def['content'] ?? false, 404);
        $d = $r->validate(['ids' => 'required|array|max:200', 'ids.*' => 'integer', 'to' => 'required|in:verify,'.implode(',', Resources::STATUSES), 'note' => 'nullable|string|max:1000']);
        $done = 0;
        foreach ($def['model']::findMany($d['ids']) as $m) {
            if ($d['to'] === 'verify') {
                $this->store->verify($m, $r->user());
            } elseif (count($d['ids']) > 1 && ! in_array($d['to'], $this->store->nextSteps($m, $r->user()), true)) {
                continue;
            } else {
                $this->store->move($m, $d['to'], $r->user(), $d['note'] ?? null);
            }
            $done++;
        }

        return response()->json(['done' => $done, 'skipped' => count($d['ids']) - $done]);
    }

    public function restore(Request $r, string $key, int $id, int $version): JsonResponse
    {
        $this->open($r, $key);
        $m = $this->store->find($key, $id);
        $v = ContentVersion::where(['versionable_type' => $m->getMorphClass(), 'versionable_id' => $id, 'version' => $version])->firstOrFail();
        $this->store->save($key, $v->snapshot, $id, $r->user()->hasPermission('content.publish'));

        return response()->json(['ok' => true]);
    }

    public function uploadAudio(Request $r): JsonResponse
    {
        $this->open($r, 'audio');
        $d = $r->validate([
            'file' => 'required|file|max:20480|mimetypes:audio/mpeg,audio/mp4,audio/ogg,audio/webm,audio/wav,audio/x-wav,audio/x-m4a,video/mp4,video/webm',
            'origin' => 'required|in:native_speaker,human,synthetic', 'voice' => 'nullable|in:male,female', 'transcript' => 'nullable|string|max:500', 'license' => 'required|string|max:160',
            'attach_type' => 'nullable|in:word,sentence', 'attach_code' => 'nullable|required_with:attach_type|string|max:40',
        ]);
        $disk = config('cmbd.media_disk');
        $a = AudioFile::create([
            'disk' => $disk, 'path' => $r->file('file')->store('audio', $disk), 'mime' => $r->file('file')->getMimeType(), 'size' => $r->file('file')->getSize(),
            'origin' => $d['origin'], 'voice' => $d['voice'] ?? null, 'transcript' => $d['transcript'] ?? null, 'license' => $d['license'], 'status' => 'published', 'uploaded_by' => $r->user()->id,
        ]);
        if (isset($d['attach_type'])) {
            $class = $d['attach_type'] === 'word' ? Word::class : ExampleSentence::class;
            $class::where('code', $d['attach_code'])->firstOrFail()->update(['audio_file_id' => $a->id]);
        }
        Audit::log('audio.uploaded', $a);

        return response()->json(['id' => $a->id, 'url' => $a->url()], 201);
    }
}
