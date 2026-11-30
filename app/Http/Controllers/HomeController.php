<?php

namespace App\Http\Controllers;

use App\Http\Presenters\SubjectPresenter;
use App\Models\Subject;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function index(): Response
    {
        /** @var array<string, string> $storefronts */
        $storefronts = config('reviews.app_store.storefronts');

        $subjects = Subject::query()
            ->withCount('reviews')
            ->with('latestIngestion')
            ->latest('updated_at')
            ->latest('id')
            ->limit(50)
            ->get();

        return Inertia::render('home', [
            'storefronts' => collect($storefronts)
                ->map(fn (string $name, string $code) => ['code' => $code, 'name' => $name])
                ->sortBy('name')
                ->values(),
            'subjects' => $subjects->map(fn (Subject $subject) => SubjectPresenter::present($subject))->values(),
        ]);
    }
}
