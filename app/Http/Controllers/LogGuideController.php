<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

/** Guia do Log: documentação de como ler o log da API (todos os usuários). */
class LogGuideController extends Controller
{
    public function index(): View
    {
        return view('logguide.index', [
            'sample' => (string) @file_get_contents(resource_path('logguide/exemplo-log.txt')),
        ]);
    }
}
