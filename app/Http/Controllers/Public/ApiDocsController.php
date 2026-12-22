<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\File;
use Inertia\Inertia;
use Inertia\Response;

/** Documentation de l'API, écrite à partir de sa description OpenAPI (§9). */
class ApiDocsController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('public/ApiDocs', [
            'spec' => File::json(base_path('docs/openapi.json')),
            'server' => url('/api/v1'),
        ]);
    }
}
