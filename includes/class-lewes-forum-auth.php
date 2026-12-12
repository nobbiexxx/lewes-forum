<?php
if (!defined('ABSPATH')) { exit; }

/** Independent forum accounts; no WordPress user accounts are used. */
final class Lewes_Forum_Auth {
    private const COOKIE = 'lewes_forum_session';
    private const SESSION_SECONDS = 2592000;

    public static function register_hooks(): void {
        add_action('init', [self::class, 'handle_requests'], 1);
    }

    private static function users_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'lewes_forum_users';
    }

    private static function set_session(int $user_id): void {
        $expires = time() + self::SESSION_SECONDS;
        $payload = $user_id . '|' . $expires;
        $value = rtrim(strtr(base64_encode($payload . '|' . hash_hmac('sha256', $payload, wp_salt('auth'))), '+/', '-_'), '=');
        setcookie(self::COOKIE, $value, [
            'expires' => $expires,
            'path' => defined('COOKIEPATH') && COOKIEPATH ? COOKIEPATH : '/',
            'secure' => is_ssl(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_COOKIE[self::COOKIE] = $value;
    }

    public static function current_user(): ?object {
        global $wpdb;
        $raw = isset($_COOKIE[self::COOKIE]) ? (string) wp_unslash($_COOKIE[self::COOKIE]) : '';
        $decoded = $raw !== '' ? base64_decode(strtr($raw, '-_', '+/'), true) : false;
        if (!is_string($decoded)) { return null; }
        $parts = explode('|', $decoded);
        if (count($parts) !== 3) { return null; }
        [$id, $expires, $signature] = $parts;
        $payload = $id . '|' . $expires;
        if (!ctype_digit($id) || !ctype_digit($expires) || (int) $expires < time()) { return null; }
        if (!hash_equals(hash_hmac('sha256', $payload, wp_salt('auth')), $signature)) { return null; }
        $table = self::users_table();
        $user = $wpdb->get_row($wpdb->prepare("SELECT user_id, username, email, status FROM {$table} WHERE user_id = %d", (int) $id));
        return ($user && $user->status === 'active') ? $user : null;
    }

    public static function handle_requests(): void {
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') { return; }
        $action = isset($_POST['lewes_forum_action']) ? sanitize_key(wp_unslash($_POST['lewes_forum_action'])) : '';
        if (!in_array($action, ['register', 'login', 'logout', 'reply'], true)) { return; }
        $nonce = isset($_POST['_lewes_forum_nonce']) ? sanitize_text_field(wp_unslash($_POST['_lewes_forum_nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'lewes_forum_' . $action)) { self::fail('security'); }

        if ($action === 'logout') {
            setcookie(self::COOKIE, '', ['expires' => time() - 3600, 'path' => defined('COOKIEPATH') && COOKIEPATH ? COOKIEPATH : '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax']);
            unset($_COOKIE[self::COOKIE]);
            self::redirect();
        }
        if ($action === 'register') { self::register_account(); }
        if ($action === 'login') { self::login_account(); }
        if ($action === 'reply') { self::submit_reply(); }
    }

    private static function register_account(): void {
        global $wpdb;
        if (!empty($_POST['forum_website'])) { self::fail('registered'); }
        $name = trim(sanitize_text_field(wp_unslash($_POST['forum_username'] ?? '')));
        $email = sanitize_email(wp_unslash($_POST['forum_email'] ?? ''));
        $password = (string) wp_unslash($_POST['forum_password'] ?? '');
        if (!preg_match('/^[A-Za-z0-9 _.-]{3,24}$/', $name) || !is_email($email) || strlen($email) > 40 || strlen($password) < 12) { self::fail('registration'); }
        $table = self::users_table();
        $exists = $wpdb->get_var($wpdb->prepare("SELECT user_id FROM {$table} WHERE username = %s OR email = %s LIMIT 1", $name, $email));
        if ($exists) { self::fail('taken'); }
        $now = current_time('mysql', true);
        $ok = $wpdb->insert($table, [
            'username' => $name, 'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
        ]);
        if (!$ok) { self::fail('registration'); }
        self::set_session((int) $wpdb->insert_id);
        self::redirect();
    }

    private static function login_account(): void {
        global $wpdb;
        $rate_key = 'lewes_forum_login_' . hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
        $attempts = (int) get_transient($rate_key);
        if ($attempts >= 8) { self::fail('login'); }
        $identity = trim(sanitize_text_field(wp_unslash($_POST['forum_identity'] ?? '')));
        $password = (string) wp_unslash($_POST['forum_password'] ?? '');
        $table = self::users_table();
        $user = $wpdb->get_row($wpdb->prepare("SELECT user_id, password_hash, status FROM {$table} WHERE username = %s OR email = %s LIMIT 1", $identity, $identity));
        if (!$user || $user->status !== 'active' || !password_verify($password, $user->password_hash)) {
            set_transient($rate_key, $attempts + 1, 15 * MINUTE_IN_SECONDS);
            self::fail('login');
        }
        delete_transient($rate_key);
        $wpdb->update($table, ['last_login_at' => current_time('mysql', true)], ['user_id' => (int) $user->user_id]);
        self::set_session((int) $user->user_id);
        self::redirect();
    }

    private static function submit_reply(): void {
        global $wpdb;
        $user = self::current_user();
        if (!$user) { self::fail('login_required'); }
        if (!empty($_POST['forum_website'])) { self::redirect(); }
        if (empty($_POST['forum_terms'])) { self::fail('terms'); }
        $thread_id = absint($_POST['forum_thread_id'] ?? 0);
        $body = trim(wp_unslash($_POST['forum_body'] ?? ''));
        $body = wp_kses($body, ['br'=>[], 'p'=>[], 'strong'=>[], 'b'=>[], 'em'=>[], 'i'=>[], 'u'=>[], 'a'=>['href'=>[], 'title'=>[]]]);
        if (!$thread_id || $body === '' || mb_strlen(wp_strip_all_tags($body)) > 10000) { self::fail('reply'); }

        $posts = Lewes_Forum_Database::legacy_table();
        $root = $wpdb->get_row($wpdb->prepare("SELECT ID, Subject, Live FROM {$posts} WHERE ID = %d", $thread_id));
        if (!$root || (int) $root->Live !== 1) { self::fail('unavailable'); }
        $previous = (int) $wpdb->get_var($wpdb->prepare("SELECT ID FROM {$posts} WHERE Live = 1 AND (ID = %d OR originID = %d) ORDER BY ID DESC LIMIT 1", $thread_id, $thread_id));
        if (!$previous) { self::fail('unavailable'); }

        $subject = 'Re: ' . (string) $root->Subject;
        $subject = function_exists('mb_substr') ? mb_substr($subject, 0, 100) : substr($subject, 0, 100);
        $ok = $wpdb->insert($posts, [
            'Subject' => $subject, 'Nickname' => (string) $user->username,
            'Email' => (string) $user->email, 'Body' => $body,
            'Postdate' => current_time('mysql'), 'originID' => $thread_id,
            'PrevRef' => $previous, 'IP' => '', 'UserID' => (string) $user->user_id,
            'Live' => 1, 'Mobile' => wp_is_mobile() ? 1 : 0, 'Dolike' => 0, 'Dislike' => 0,
        ]);
        if (!$ok) {
            error_log('Lewes Forum: reply insert failed: ' . $wpdb->last_error);
            self::fail('reply');
        }
        wp_safe_redirect(Lewes_Forum_Archive::thread_url($thread_id, (string) $root->Subject));
        exit;
    }

    public static function render_reply_area(int $thread_id): string {
        $user = self::current_user();
        $message = sanitize_key(wp_unslash($_GET['forum_message'] ?? ''));
        $messages = [
            'security'=>'Your form expired. Please try again.',
            'registration'=>'Registration failed. Use a 3–24 character username, an email address up to 40 characters, and a password of at least 12 characters.',
            'taken'=>'That username or email address is already registered.',
            'login'=>'Those login details were not recognised.',
            'login_required'=>'Please log in before replying.',
            'terms'=>'Please confirm that you agree to follow the forum rules.',
            'reply'=>'Your response could not be posted. Please check it and try again.',
            'unavailable'=>'This discussion is no longer available for replies.',
        ];
        $html = '<section class="lewes-forum__reply-area"><h3>Your response</h3>';
        if (isset($messages[$message])) { $html .= '<p class="lewes-forum__notice" role="alert">' . esc_html($messages[$message]) . '</p>'; }
        if ($user) {
            $html .= '<p>Posting as <strong>' . esc_html($user->username) . '</strong></p>';
            $html .= '<form method="post" class="lewes-forum__form">' . wp_nonce_field('lewes_forum_logout', '_lewes_forum_nonce', true, false);
            $html .= '<input type="hidden" name="lewes_forum_action" value="logout"><button type="submit">Log out</button></form>';
            $html .= '<form method="post" class="lewes-forum__form">' . wp_nonce_field('lewes_forum_reply', '_lewes_forum_nonce', true, false);
            $html .= '<input type="hidden" name="lewes_forum_action" value="reply"><input type="hidden" name="forum_thread_id" value="' . $thread_id . '">';
            $html .= '<label for="lewes-forum-body">Response</label><textarea id="lewes-forum-body" name="forum_body" rows="7" maxlength="20000" required></textarea>';
            $html .= '<label class="lewes-forum__terms"><input type="checkbox" name="forum_terms" value="1" required> I agree to follow the forum rules.</label>';
            $html .= '<div class="lewes-forum__honeypot"><label>Leave empty<input name="forum_website" tabindex="-1" autocomplete="off"></label></div><button type="submit">Post response</button></form>';
        } else {
            $html .= '<p>You must log in or register to post a response.</p><div class="lewes-forum__account-grid">';
            $html .= '<form method="post" class="lewes-forum__form"><h4>Log in</h4>' . wp_nonce_field('lewes_forum_login', '_lewes_forum_nonce', true, false);
            $html .= '<input type="hidden" name="lewes_forum_action" value="login"><label>Username or email<input name="forum_identity" required autocomplete="username"></label>';
            $html .= '<label>Password<input type="password" name="forum_password" required autocomplete="current-password"></label><button type="submit">Log in</button></form>';
            $html .= '<form method="post" class="lewes-forum__form"><h4>Register</h4>' . wp_nonce_field('lewes_forum_register', '_lewes_forum_nonce', true, false);
            $html .= '<input type="hidden" name="lewes_forum_action" value="register"><label>Name (3–24 characters)<input name="forum_username" maxlength="24" required autocomplete="username"></label>';
            $html .= '<label>Email (maximum 40 characters)<input type="email" name="forum_email" maxlength="40" required autocomplete="email"></label>';
            $html .= '<label>Password (at least 12 characters)<input type="password" name="forum_password" minlength="12" required autocomplete="new-password"></label>';
            $html .= '<div class="lewes-forum__honeypot"><label>Leave empty<input name="forum_website" tabindex="-1" autocomplete="off"></label></div><button type="submit">Create forum account</button></form></div>';
        }
        return $html . '</section>';
    }

    private static function fail(string $message): void {
        $url = self::request_url();
        wp_safe_redirect(add_query_arg('forum_message', $message, $url) . '#Lewes');
        exit;
    }

    private static function redirect(): void {
        wp_safe_redirect(self::request_url() . '#Lewes');
        exit;
    }

    private static function request_url(): string {
        $host = sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST'] ?? ''));
        $uri = wp_unslash($_SERVER['REQUEST_URI'] ?? '/forum/');
        return remove_query_arg('forum_message', (is_ssl() ? 'https://' : 'http://') . $host . $uri);
    }
}
