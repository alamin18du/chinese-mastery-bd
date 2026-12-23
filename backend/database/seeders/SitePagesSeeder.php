<?php

namespace Database\Seeders;

use App\Models\BlogPost;
use App\Models\Faq;
use App\Models\Page;
use Illuminate\Database\Seeder;

class SitePagesSeeder extends Seeder
{
    use ReadsData;

    public function run(): void
    {
        if (Page::exists()) {
            return;
        }
        foreach ($this->json('site')['faqs'] as $i => $f) {
            $m = Faq::create(['position' => $i, 'status' => 'published']);
            $m->setText('question', $f['question']);
            $m->setText('answer', $f['answer']);
        }
        foreach ($this->json('site')['pages'] as $slug => $p) {
            $m = Page::create(['slug' => $slug, 'status' => 'published']);
            $m->setText('title', $p['title']);
            $m->setText('body', $p['body']);
        }
        foreach ($this->json('site')['posts'] as $slug => $p) {
            $m = BlogPost::create(['slug' => $slug, 'status' => 'published', 'published_at' => now()]);
            foreach (['title', 'excerpt', 'body'] as $f) {
                $m->setText($f, $p[$f]);
            }
        }
    }
}
