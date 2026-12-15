<?php

namespace App\Enums;

/**
 * Where people sign in: VATSIM Connect, or VATSIM Scandinavia's Handover. Both vouch for a VATSIM
 * CID, so a VATSIM member lands on the same User through either.
 *
 * A Hub offers every one it has set up, though one is recommended. The value is also its Socialite
 * driver, its config key in services and the /auth/{provider} path.
 */
enum SignInProvider: string
{
    case Vatsim = 'vatsim';
    case Handover = 'handover';

    /** @return list<self> */
    public static function setUp(): array
    {
        return array_values(array_filter(self::cases(), fn (self $provider) => $provider->isSetUp()));
    }

    public function isSetUp(): bool
    {
        if (blank(config("services.{$this->value}.client_id"))) {
            return false;
        }

        return filled(config("services.{$this->value}.client_secret"));
    }

    public function label(): string
    {
        return match ($this) {
            self::Vatsim => 'VATSIM',
            self::Handover => 'VATSIM Scandinavia',
        };
    }

    public function signInLabel(): string
    {
        return __('Sign in with :provider', ['provider' => $this->label()]);
    }
}
