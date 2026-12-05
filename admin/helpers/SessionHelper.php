<?php

namespace App\Helpers;

class SessionHelper
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }

    public static function setFlash(
        string $type,
        string $message
    ): void {
        self::start();

        $_SESSION['flash'] = [
            'type' => $type,
            'message' => $message
        ];
    }

    public static function getFlash(): ?array
    {
        self::start();

        $flash = $_SESSION['flash'] ?? null;

        unset($_SESSION['flash']);

        return $flash;
    }

    public static function getUser(): ?array
    {
        self::start();

        return $_SESSION['user'] ?? null;
    }

    public static function setUser(array $user): void
    {
        self::start();
        session_regenerate_id(true);

        $userId = (int) ($user['user_id'] ?? $user['id'] ?? 0);

        $_SESSION['user'] = [
            'id'        => $userId,
            'user_id'   => $userId,
            'full_name' => (string) ($user['full_name'] ?? ''),
            'email'     => (string) ($user['email'] ?? ''),
            'role_id'   => (int) ($user['role_id'] ?? 0),
            'role_name' => (string) ($user['role_name'] ?? ''),
        ];
    }

    public static function isLoggedIn(): bool
    {
        self::start();

        return !empty($_SESSION['user']) && is_array($_SESSION['user']);
    }

    public static function hasRole(string|array $roles): bool
    {
        if (!self::isLoggedIn()) {
            return false;
        }

        $currentRole = (string) ($_SESSION['user']['role_name'] ?? '');

        if (is_array($roles)) {
            return in_array($currentRole, $roles, true);
        }

        return $currentRole === $roles;
    }

  public static function logout(): void
{
    self::start();

    unset($_SESSION['user']);
    // unset($_SESSION['cart']);

    session_regenerate_id(true);
}
}
