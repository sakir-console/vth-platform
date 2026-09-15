<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Support\Web\SpaShell;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Serves the Vue shell for known routes and a real 404 for unknown ones.
 * API, Sanctum and asset paths never receive the HTML shell.
 */
final class SpaPageController extends Controller
{
    public function __construct(private readonly SpaShell $shell) {}

    public function home(): Response
    {
        return $this->shell->render('home');
    }

    public function login(): Response
    {
        return $this->shell->render('login', noindex: true);
    }

    public function staffLogin(): Response
    {
        return $this->shell->render('staffLogin', noindex: true);
    }

    public function account(): Response
    {
        return $this->shell->render('account', noindex: true);
    }

    public function accountPassword(): Response
    {
        return $this->shell->render('accountPassword', noindex: true);
    }

    /**
     * Signed-in panel sections and institute registration. The page key is a
     * route default; the client guards navigation and the API authorises data.
     */
    public function section(Request $request): Response
    {
        return $this->shell->render((string) $request->route('page'), noindex: true);
    }

    public function notFound(Request $request): Response
    {
        if ($request->is('api', 'api/*', 'sanctum/*', 'build/*', 'storage/*')) {
            throw new NotFoundHttpException;
        }

        return $this->shell->render('notFound', 404, noindex: true);
    }
}
