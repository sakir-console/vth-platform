<?php

namespace App\Modules\IdentityAccess\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Actions\EndWebSession;
use App\Modules\IdentityAccess\Actions\StartWebSession;
use App\Modules\IdentityAccess\Http\Requests\StartSessionRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Browser sign-in and sign-out. A successful sign-in returns no body; the
 * client then reads GET /api/v1/me.
 */
final class SessionController extends Controller
{
    public function store(StartSessionRequest $request, StartWebSession $startWebSession): Response
    {
        $startWebSession->handle($request, $request->identifier(), $request->password(), $request->loginMode());

        return response()->noContent();
    }

    public function destroy(Request $request, EndWebSession $endWebSession): Response
    {
        $endWebSession->handle($request);

        return response()->noContent();
    }
}
