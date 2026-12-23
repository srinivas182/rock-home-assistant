<?php

namespace App\Http\Controllers\Auth;

use App\Assistant\Identity\BridgeTokenVerifier;
use App\Assistant\Identity\InvalidBridgeToken;
use App\Assistant\Identity\Role;
use App\Http\Controllers\Controller;
use App\Models\AdminActivity;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Back office single sign-on with RightAlly.
 *
 *   /admin/sso/start     -> RightAlly /ai_bridge/sso (must be logged in there)
 *   /admin/sso/callback  <- one-time 60-second token, purpose "sso"
 */
class AdminSsoController extends Controller
{
    public function start(Request $request): RedirectResponse
    {
        $target = (string) config('assistant.rightally.sso_url');
        $return = url('/admin');

        return redirect()->away($target.'?return='.rawurlencode($return));
    }

    public function callback(Request $request, BridgeTokenVerifier $verifier): RedirectResponse
    {
        try {
            $actor = $verifier->verify((string) $request->query('token', ''), 'sso');
        } catch (InvalidBridgeToken) {
            return redirect('/admin/login')->with('status', 'That sign-in link has expired. Please try again.');
        }

        if (! in_array($actor->role, [Role::Admin, Role::Staff], true)) {
            abort(403);
        }

        $user = User::query()->firstOrNew(['rightally_ref' => $actor->key()]);
        $user->fill([
            'name' => $actor->displayName ?: ucfirst($actor->role->value).' '.$actor->id,
            'email' => $user->email ?: $actor->key().'@rightally.local',
            'role' => $actor->role->value,
            'admin_level' => $actor->adminLevel,
            'staff_permissions' => $actor->staffPermissions,
            'last_login_at' => now(),
        ]);
        if (! $user->exists) {
            $user->password = bin2hex(random_bytes(32)); // never used: SSO only
        }
        $user->save();

        if (! $user->canAccessPanel(filament()->getPanel('admin'))) {
            abort(403, 'Your RightAlly role does not include the AI back office.');
        }

        Auth::login($user);
        $request->session()->regenerate();
        AdminActivity::record('auth.sso_login', $user);

        $return = (string) $request->query('return', '');

        return redirect()->to(str_starts_with($return, url('/admin')) ? $return : '/admin');
    }
}
