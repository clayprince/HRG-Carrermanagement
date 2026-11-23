<?php

/**
 * Recruitment_Auth — authentication and authorization.
 *
 * Menggunakan WordPress authentication API.
 * Jangan membuat sistem password sendiri.
 *
 * Tanggung jawab:
 * - login
 * - logout
 * - pengecekan user login
 * - pengecekan capability/role
 * - proteksi halaman admin
 */
class Recruitment_Auth {

    /**
     * Log in a user via WordPress authentication.
     *
     * @param string $username Username or email.
     * @param string $password Plain-text password.
     * @return bool True on successful authentication, false on failure.
     */
    public function login( string $username, string $password ): bool {
        $result = wp_signon(
            [
                'user_login'    => trim( $username ),
                'user_password' => $password,
                'remember'      => false,
            ],
            false
        );

        return ! is_wp_error( $result );
    }

    /**
     * Log out the current user.
     */
    public function logout(): void {
        wp_logout();
    }

    /**
     * Check whether the current user has a given capability.
     *
     * @param string $capability WordPress capability slug (e.g. 'manage_options').
     * @return bool
     */
    public function current_user_can( string $capability ): bool {
        return current_user_can( $capability );
    }
}
