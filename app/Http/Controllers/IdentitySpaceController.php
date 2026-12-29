<?php

namespace App\Http\Controllers;

use App\Services\IdentityLinkService;
use App\Services\IdentitySpaceService;
use App\Support\LoginIdentity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * « MES ASSOCIATIONS » : sélection d'espace, rattachement volontaire,
 * regroupement de comptes et protection de l'email de connexion.
 */
class IdentitySpaceController extends Controller
{
    public function __construct(
        private readonly IdentitySpaceService $spaces,
        private readonly IdentityLinkService $links,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        $identity = LoginIdentity::fromRequest($request);
        abort_unless($identity !== null, 401);

        return Inertia::render('Identite/MesAssociations', [
            'spaces' => $this->spaces->spaces($identity)->values(),
            'activeAssociationId' => $request->session()->get(IdentitySpaceService::SESSION_ASSOCIATION),
            'activeSpace' => $request->session()->get(IdentitySpaceService::SESSION_SPACE),
            'loginEmail' => $identity->login(),
            'pendingMembers' => $this->links->pendingMembersFor($identity)->map(fn ($m) => [
                'id' => $m->id,
                'nom' => trim($m->prenom.' '.$m->nom),
                'association_id' => $m->association_id,
                'association_nom' => $m->association?->nom,
            ])->values(),
            'codeInfo' => $this->links->activeCodeInfo($identity),
            'generatedCode' => $request->session()->pull('identity.link_code'),
            'promptSelectModal' => (bool) $request->session()->pull('identity.prompt_select_modal', false)
                || $request->boolean('choisir'),
        ]);
    }

    public function select(Request $request): RedirectResponse
    {
        $identity = LoginIdentity::fromRequest($request);
        abort_unless($identity !== null, 401);

        $validated = $request->validate([
            'association_id' => 'required|integer',
            'space' => 'required|in:gestion,membre',
        ]);

        $result = $this->spaces->switchTo(
            $request,
            $identity,
            (int) $validated['association_id'],
            (string) $validated['space'],
        );

        return redirect($result['href'])->with('success', 'Espace sélectionné.');
    }

    public function issueCode(Request $request): RedirectResponse
    {
        $identity = LoginIdentity::fromRequest($request);
        abort_unless($identity !== null, 401);

        $code = $this->links->issueCode($identity);

        return back()->with('identity.link_code', $code)
            ->with('success', 'Nouveau code de rattachement généré. Il est valable '.(int) config('rattachement.code_ttl_minutes', 5).' minutes et ne sera affiché qu’à vous.');
    }

    public function revokeCode(Request $request): RedirectResponse
    {
        $identity = LoginIdentity::fromRequest($request);
        abort_unless($identity !== null, 401);

        $this->links->revokeCode($identity);

        return back()->with('success', 'Code de rattachement révoqué.');
    }

    public function rattacher(Request $request): RedirectResponse
    {
        $identity = LoginIdentity::fromRequest($request);
        abort_unless($identity !== null, 401);

        $validated = $request->validate([
            'code' => 'required|string|max:40',
            'member_id' => 'required|integer',
            'current_password' => 'required|string',
        ]);

        $this->links->redeemCode(
            $request,
            $identity,
            (string) $validated['code'],
            (int) $validated['member_id'],
            (string) $validated['current_password'],
        );

        return back()->with('success', 'Votre adhésion a été rattachée à votre compte.');
    }

    public function startMerge(Request $request): RedirectResponse
    {
        $identity = LoginIdentity::fromRequest($request);
        abort_unless($identity !== null, 401);

        $validated = $request->validate([
            'other_email' => 'required|email',
            'other_password' => 'required|string',
            'current_password' => 'required|string',
            'keep' => 'required|in:current,other',
        ]);

        $this->links->startMerge(
            $request,
            $identity,
            (string) $validated['other_email'],
            (string) $validated['other_password'],
            (string) $validated['current_password'],
            (string) $validated['keep'],
        );

        return back()->with('success', 'Un lien de confirmation a été envoyé à l’autre adresse e-mail pour finaliser le regroupement.');
    }

    public function confirmMerge(Request $request, string $token): RedirectResponse
    {
        $result = $this->links->confirmMerge($token, $request);

        return redirect()->route('login')->with(
            'success',
            "Regroupement effectué : {$result['transferred']} rattachement(s) transféré(s), {$result['conflicts']} conflit(s) résolu(s). Reconnectez-vous avec le compte conservé."
        );
    }

    public function startEmailChange(Request $request): RedirectResponse
    {
        $identity = LoginIdentity::fromRequest($request);
        abort_unless($identity !== null, 401);

        $validated = $request->validate([
            'new_email' => 'required|email',
            'current_password' => 'required|string',
        ]);

        $this->links->startEmailChange(
            $request,
            $identity,
            (string) $validated['new_email'],
            (string) $validated['current_password'],
        );

        return back()->with('success', 'Un lien de confirmation a été envoyé à la nouvelle adresse e-mail.');
    }

    public function confirmEmailChange(Request $request, string $token): RedirectResponse
    {
        $this->links->confirmEmailChange($token, $request);

        return redirect()->route('login')->with('success', 'Votre adresse e-mail de connexion a été modifiée. Reconnectez-vous.');
    }
}
