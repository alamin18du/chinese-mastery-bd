<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Error messages in the language of the page. Texts are in lang/{locale}.json and lang/{locale}/validation.php. */
class SpeakLearnersLanguage
{
    public function handle(Request $request, Closure $next)
    {
        $locale = $request->header('X-Locale');
        if (in_array($locale, config('cmbd.locales'), true)) {
            app()->setLocale($locale);
        }
        $r = $next($request);
        if ($r instanceof JsonResponse && $r->getStatusCode() >= 400 && $locale !== 'en') {
            $d = $r->getData(true);
            if (isset($d['message']) && is_string($d['message'])) {
                $d['message'] = __($d['message']);
            }
            foreach ($d['errors'] ?? [] as $k => $list) {
                $d['errors'][$k] = array_map(fn ($m) => __($m), $list);
            }
            $r->setData($d);
        }

        return $r;
    }
}
