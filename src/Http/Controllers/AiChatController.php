<?php

namespace Modules\AiChat\Http\Controllers;

use Inertia\Inertia;

class AiChatController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return Inertia::render('AiChat::Index', [
            'message' => 'Welcome to AiChat Module',
            'module' => 'aichat',
        ]);
    }
}
