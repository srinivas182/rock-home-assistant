<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * HomeRock AI assistant bridge.
 *
 * The only file added to the existing RightAlly CodeIgniter 3 application.
 * It reads the CURRENT session (admin, staff or agent) and hands the AI
 * service a short-lived, HMAC-signed token describing who is asking. It never
 * writes to the database and changes no existing behaviour.
 *
 * Routes (CodeIgniter default routing, so routes.php is untouched):
 *   GET /ai_bridge/token          Same-origin XHR from the chat widget.
 *                                 Returns {"token": "...", "expires_in": 300}.
 *   GET /ai_bridge/sso?return=URL Back office single sign-on for admin and
 *                                 staff. Redirects to the AI service with a
 *                                 60-second one-time token.
 *
 * Required .env keys (read with getenv, falling back to $_SERVER):
 *   AI_BRIDGE_SECRET   At least 32 random bytes, shared with the AI service.
 *   AI_SERVICE_URL     e.g. https://ai.homerockrealty.com (no trailing slash).
 *
 * Compatible with PHP 7.4 and CodeIgniter 3.
 */
class Ai_bridge extends CI_Controller
{
    /** Token lifetime for chat requests, in seconds. */
    const CHAT_TTL = 300;

    /** Token lifetime for back office single sign-on, in seconds. */
    const SSO_TTL = 60;

    const ISSUER = 'homerock-rightally';
    const AUDIENCE = 'homerock-ai';

    public function __construct()
    {
        parent::__construct();
        $this->load->library('session');
        $this->load->database();
    }

    /**
     * Issue a chat token for the logged-in user.
     *
     * Only answers same-origin XHR requests so another site cannot read a
     * token through a logged-in browser.
     */
    public function token()
    {
        $this->output->set_header('Cache-Control: no-store');
        $this->output->set_header('X-Content-Type-Options: nosniff');

        if (!$this->is_same_origin_xhr()) {
            return $this->json(['error' => 'forbidden'], 403);
        }

        $secret = $this->env('AI_BRIDGE_SECRET');
        if (strlen($secret) < 32) {
            log_message('error', 'Ai_bridge: AI_BRIDGE_SECRET missing or shorter than 32 characters');
            return $this->json(['error' => 'not_configured'], 503);
        }

        $actor = $this->resolve_actor();
        if ($actor === null) {
            return $this->json(['error' => 'not_logged_in'], 401);
        }

        $actor['purpose'] = 'chat';
        $actor['mobile_token'] = $this->mobile_access_token($actor);

        return $this->json([
            'token' => $this->sign($actor, self::CHAT_TTL, $secret),
            'expires_in' => self::CHAT_TTL,
            'service_url' => $this->env('AI_SERVICE_URL'),
        ]);
    }

    /**
     * Back office single sign-on. Admin and staff only.
     */
    public function sso()
    {
        $this->output->set_header('Cache-Control: no-store');

        $secret = $this->env('AI_BRIDGE_SECRET');
        $serviceUrl = rtrim($this->env('AI_SERVICE_URL'), '/');
        if (strlen($secret) < 32 || $serviceUrl === '') {
            show_error('AI assistant is not configured.', 503);
            return;
        }

        $actor = $this->resolve_actor();
        if ($actor === null || !in_array($actor['role'], ['admin', 'staff'], true)) {
            redirect(site_url('site/admin'));
            return;
        }

        $actor['purpose'] = 'sso';
        $token = $this->sign($actor, self::SSO_TTL, $secret);

        // Only ever send the token back to the configured AI service.
        $return = (string) $this->input->get('return', true);
        $callback = $serviceUrl . '/admin/sso/callback';
        if ($return !== '' && strpos($return, $serviceUrl . '/') === 0) {
            $callback .= '?return=' . rawurlencode($return) . '&token=' . rawurlencode($token);
        } else {
            $callback .= '?token=' . rawurlencode($token);
        }

        redirect($callback);
    }

    /**
     * Work out who is logged in from the existing session keys.
     *
     * Admin: admin_id + session, no staff flag (role from admin.role).
     * Staff: admin_id = staffs.id, staff = TRUE, designation = permission array.
     * Agent: user_id = member.id + session.
     *
     * @return array|null
     */
    protected function resolve_actor()
    {
        $sessionKey = trim((string) $this->session->userdata('session'));
        if ($sessionKey === '') {
            return null;
        }

        $adminId = (int) $this->session->userdata('admin_id');
        $isStaff = (bool) $this->session->userdata('staff');

        if ($adminId > 0 && $isStaff) {
            $staff = $this->db->select('id, name')->get_where('staffs', ['id' => $adminId], 1)->row();
            if (!$staff) {
                return null;
            }
            return [
                'sub' => 'staff:' . (int) $staff->id,
                'role' => 'staff',
                'name' => (string) $staff->name,
                'staff_perms' => $this->staff_permissions($this->session->userdata('designation')),
            ];
        }

        if ($adminId > 0) {
            $admin = $this->db->select('id, name, username, role, session')->get_where('admin', ['id' => $adminId], 1)->row();
            if (!$admin || !hash_equals((string) $admin->session, $sessionKey)) {
                return null;
            }
            return [
                'sub' => 'admin:' . (int) $admin->id,
                'role' => 'admin',
                'admin_level' => $admin->role === 'super' ? 'super' : 'admin',
                'name' => (string) $admin->name,
                'login' => (string) $admin->username,
            ];
        }

        $memberId = (string) $this->session->userdata('user_id');
        if ($memberId !== '') {
            $member = $this->db->select('id, name, last_name, email, status')->get_where('member', ['id' => $memberId], 1)->row();
            if (!$member || !in_array($member->status, ['Active', 'Inactive', 'Suspend'], true)) {
                return null;
            }
            return [
                'sub' => 'agent:' . (int) $member->id,
                'role' => 'agent',
                'name' => trim($member->name . ' ' . $member->last_name),
                'login' => (string) $member->email,
            ];
        }

        return null;
    }

    /**
     * Turn the stored designation array into a flat list of granted keys.
     *
     * @param mixed $designation
     * @return string[]
     */
    protected function staff_permissions($designation)
    {
        if (!is_array($designation)) {
            return [];
        }
        $granted = [];
        foreach ($designation as $key => $value) {
            if (is_string($key) && $value) {
                $granted[] = $key;
            } elseif (is_int($key) && is_string($value) && $value !== '') {
                $granted[] = $value;
            }
        }
        return array_values(array_unique($granted));
    }

    /**
     * Issue a 1-hour mobile API access token for admins and agents, using the
     * existing Mobile_jwt_auth library, so the AI service can call
     * /api/mobile/v1/* as this exact user. Staff have no mobile API role.
     *
     * @param array $actor
     * @return string|null
     */
    protected function mobile_access_token(array $actor)
    {
        if (!in_array($actor['role'], ['admin', 'agent'], true) || empty($actor['login'])) {
            return null;
        }
        $this->load->helper('rightally');
        $this->load->library('rightally/Mobile_jwt_auth', null, 'mobile_jwt');
        if (!$this->mobile_jwt->is_configured()) {
            return null;
        }
        list(, $id) = explode(':', $actor['sub'], 2);
        $pair = $this->mobile_jwt->issue_token_pair(
            (int) $id,
            $actor['login'],
            $actor['role'] === 'admin' ? 'admin' : 'member'
        );
        return is_array($pair) && isset($pair['access_token']) ? (string) $pair['access_token'] : null;
    }

    /**
     * Sign claims as a compact HS256 JWT.
     *
     * @param array $claims
     * @param int $ttl
     * @param string $secret
     * @return string
     */
    protected function sign(array $claims, $ttl, $secret)
    {
        unset($claims['login']);
        $now = time();
        $claims = array_merge($claims, [
            'iss' => self::ISSUER,
            'aud' => self::AUDIENCE,
            'iat' => $now,
            'nbf' => $now - 5,
            'exp' => $now + (int) $ttl,
            'jti' => bin2hex(random_bytes(16)),
        ]);
        $header = $this->b64(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $payload = $this->b64(json_encode($claims, JSON_UNESCAPED_UNICODE));
        $signature = $this->b64(hash_hmac('sha256', $header . '.' . $payload, $secret, true));
        return $header . '.' . $payload . '.' . $signature;
    }

    /** @return bool */
    protected function is_same_origin_xhr()
    {
        if ($this->input->get_request_header('X-Requested-With', true) !== 'XMLHttpRequest') {
            return false;
        }
        $origin = (string) $this->input->get_request_header('Origin', true);
        if ($origin === '') {
            // Same-origin GET requests usually omit Origin; Sec-Fetch-Site confirms it.
            $site = (string) $this->input->get_request_header('Sec-Fetch-Site', true);
            return $site === '' || $site === 'same-origin';
        }
        $base = parse_url(base_url());
        $expected = $base['scheme'] . '://' . $base['host'] . (isset($base['port']) ? ':' . $base['port'] : '');
        return hash_equals($expected, $origin);
    }

    /** @return string */
    protected function b64($data)
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /** @return string */
    protected function env($key)
    {
        // Prefer the app's own .env loader (application/helpers/env_helper.php).
        if (function_exists('env')) {
            $fromHelper = \env($key, null);
            if ($fromHelper !== null && $fromHelper !== '') {
                return trim((string) $fromHelper);
            }
        }
        $value = getenv($key);
        if ($value === false && isset($_SERVER[$key])) {
            $value = $_SERVER[$key];
        }
        if ($value === false && isset($_ENV[$key])) {
            $value = $_ENV[$key];
        }
        return $value === false ? '' : trim((string) $value);
    }

    protected function json(array $body, $status = 200)
    {
        $this->output
            ->set_status_header($status)
            ->set_content_type('application/json', 'utf-8')
            ->set_output(json_encode($body));
        return null;
    }
}
