<?php

namespace App\Support;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * An app-only Microsoft Graph access token (client-credentials flow) for the Entra app that is
 * also used for sign-in. Cached for 50 minutes (tokens live about 60). Used to send mail and to
 * read the user directory.
 */
class GraphToken
{
    /**
     * @param  callable(Response): string  $explain  turns a failed token response into a readable message
     */
    public static function get(string $tenant, string $clientId, string $clientSecret, callable $explain): string
    {
        $key = 'graph-mail-token:'.sha1($tenant.'|'.$clientId);

        return Cache::remember($key, now()->addMinutes(50), function () use ($tenant, $clientId, $clientSecret, $explain) {
            $response = Http::asForm()->timeout(30)->post(
                'https://login.microsoftonline.com/'.rawurlencode($tenant).'/oauth2/v2.0/token',
                [
                    'grant_type' => 'client_credentials',
                    'client_id' => $clientId,
                    'client_secret' => $clientSecret,
                    'scope' => 'https://graph.microsoft.com/.default',
                ],
            );

            if (! $response->successful() || ! $response->json('access_token')) {
                throw new RuntimeException($explain($response));
            }

            return (string) $response->json('access_token');
        });
    }

    /** Which Graph app settings are missing for app-only calls (empty = ready). */
    public static function missing(): array
    {
        $missing = [];
        foreach (['client_id' => 'MICROSOFT_CLIENT_ID', 'client_secret' => 'MICROSOFT_CLIENT_SECRET'] as $key => $env) {
            if (blank(config("services.microsoft.$key"))) {
                $missing[] = $env;
            }
        }
        // App-only tokens need the real tenant, not the multi-tenant "common" endpoint used for sign-in.
        if (in_array((string) config('services.microsoft.tenant'), ['', 'common', 'organizations', 'consumers'], true)) {
            $missing[] = 'MICROSOFT_TENANT_ID';
        }

        return $missing;
    }

    /** The error key (admin.mail.errors.*) for a failed Graph / Entra response. */
    public static function errorKey(Response $response): string
    {
        $code = (string) ($response->json('error.code') ?? $response->json('error') ?? '');
        $detail = (string) ($response->json('error.message') ?? $response->json('error_description') ?? '');

        return match (true) {
            in_array($code, ['invalid_client', 'unauthorized_client'], true) || str_contains($detail, 'AADSTS7000215') => 'bad_secret',
            str_contains($detail, 'AADSTS7000222') => 'expired_secret',
            in_array($code, ['invalid_request', 'invalid_tenant'], true) || str_contains($detail, 'AADSTS90002') => 'bad_tenant',
            $response->status() === 403 || in_array($code, ['ErrorAccessDenied', 'Authorization_RequestDenied'], true) => 'access_denied',
            $response->status() === 404 || in_array($code, ['ErrorInvalidUser', 'MailboxNotEnabledForRESTAPI', 'ResourceNotFound'], true) => 'mailbox_not_found',
            default => 'generic',
        };
    }

    public static function detail(Response $response): string
    {
        return mb_substr((string) ($response->json('error.message') ?? $response->json('error_description') ?? ''), 0, 200);
    }
}
