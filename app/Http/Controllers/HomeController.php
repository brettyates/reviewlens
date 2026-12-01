<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    /**
     * The search bar, centred. Storefronts and the History list are shared props
     * (HandleInertiaRequests), since the bar is on every page.
     */
    public function index(): Response
    {
        return Inertia::render('home');
    }
}
