<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\LeaseRuleViolation;
use App\Exceptions\InvitationException;
use App\Exceptions\LeaseException;
use App\Services\Invitations\AcceptInvitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use JsonException;

final class InvitationController
{
    /**
     * Abrir não muda nada, porque leitor de e-mail abre link sozinho. Quem não tem conta volta para cá
     * depois de criar uma.
     */
    public function show(Request $request, AcceptInvitation $acceptInvitation, string $token): Response
    {
        $invitation = $acceptInvitation->find($token);
        if (is_null($invitation)) {
            return response()->view('invitations.unusable', status: 410);
        }

        $user = $request->user();
        if (! is_null($user) && ! $acceptInvitation->isFor($invitation, $user)) {
            return response()->view('invitations.other-account', [
                'invited' => Str::mask($invitation->email, '•', 1, max(1, (int) mb_strpos($invitation->email, '@') - 1)),
                'current' => $user->email,
            ], 403);
        }

        if (is_null($user)) {
            redirect()->setIntendedUrl($request->fullUrl());
            $request->session()->put('invited_email', $invitation->email);
        }

        return response()->view('invitations.show', [
            'token' => $token,
            'email' => $invitation->email,
            'landlord' => $invitation->landlord()->firstOrFail()->name,
            'address' => $invitation->property()->firstOrFail()->address(),
            'role' => $invitation->role,
        ]);
    }

    /**
     * @throws JsonException
     */
    public function accept(Request $request, AcceptInvitation $acceptInvitation, string $token): RedirectResponse|Response
    {
        try {
            $lease = $acceptInvitation->accept($token, $request->user() ?? abort(401));
        } catch (InvitationException) {
            return $this->show($request, $acceptInvitation, $token);
        } catch (LeaseException|LeaseRuleViolation $exception) {
            return redirect()->route('invitations.show', $token)->withErrors(['invitation' => $exception->getMessage()]);
        }

        $request->session()->forget('invited_email');

        if ($lease->tenant_id !== $request->user()->id) {
            return redirect()->route('guarantor.leases.show', $lease)->with('status', 'Convite aceito e e-mail confirmado.');
        }

        return redirect()->route('tenant.dashboard')->with('status', 'Convite aceito e e-mail confirmado. O contrato aparece aqui quando o locador enviar.');
    }
}
