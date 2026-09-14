<?php

namespace App\Http\Middleware;

use App\Support\Web\SpaShell;
use App\Support\Web\VisualFixtures;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Second line of defence for visual fixture routes: even if a fixture route
 * were registered, any environment other than local or testing answers with
 * the ordinary 404 page.
 */
final class EnsureVisualFixturesEnabled
{
    public function __construct(private readonly SpaShell $shell) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! VisualFixtures::enabled()) {
            return $this->shell->render('notFound', 404, noindex: true);
        }

        return $next($request);
    }
}
