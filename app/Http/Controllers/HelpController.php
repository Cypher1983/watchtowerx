<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

class HelpController extends Controller
{
    /**
     * The manual is the same for everyone; the page hides the sections whose
     * screens the signed-in user cannot open (from the shared `can` flags).
     */
    public function index(): Response
    {
        return Inertia::render('Help/Index');
    }
}
