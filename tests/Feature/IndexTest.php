<?php

namespace Modules\AiChat\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_index_page_renders(): void
    {
        // `false`: module pages live outside the paths Inertia checks for page files.
        $this->get('/ai-chat')->assertOk()->assertInertia(fn ($page) => $page
            ->component('AiChat::Index', false)
            ->where('module', 'aichat')
        );
    }
}
