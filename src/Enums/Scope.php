<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Enums;

/**
 * Common LINE Login scopes. Any other scope LINE supports can be passed as a plain string.
 *
 * @see https://developers.line.biz/en/docs/line-login/integrate-line-login/#scopes
 */
enum Scope: string
{
    /** The user's ID, display name, profile image and status message. */
    case Profile = 'profile';

    /** Adds an ID token to the token response. */
    case OpenId = 'openid';

    /** Adds the user's email address to the ID token. Needs "openid" and the email permission. */
    case Email = 'email';

    /**
     * Turn scopes (enum cases or strings) into a list of unique scope strings.
     *
     * @param  iterable<mixed>  $scopes
     * @return list<string>
     */
    public static function normalize(iterable $scopes): array
    {
        $values = [];

        foreach ($scopes as $scope) {
            $value = match (true) {
                $scope instanceof self => $scope->value,
                is_string($scope) => trim($scope),
                default => '',
            };

            if ($value !== '' && ! in_array($value, $values, true)) {
                $values[] = $value;
            }
        }

        return $values;
    }
}
