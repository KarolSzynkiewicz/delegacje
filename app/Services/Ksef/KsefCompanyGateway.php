<?php

namespace App\Services\Ksef;

use App\Exceptions\KsefException;
use App\Models\KsefCredential;

/**
 * Wywołanie chronionego endpointu KSeF w imieniu spółki.
 *
 * Pilnuje kolejno: blokady po 429 zapisanej na spółce, lokalnego budżetu zapytań,
 * ważnego tokena i jednego ponowienia po 401 (token unieważniony przed `validUntil`).
 */
class KsefCompanyGateway
{
    public function __construct(
        private readonly KsefAuthenticator $authenticator,
        private readonly KsefRateBudget $budget,
    ) {}

    /**
     * @template T
     *
     * @param  'metadata'|'invoice'  $bucket
     * @param  callable(KsefClient, string): T  $call
     * @return T
     */
    public function call(KsefCredential $credential, string $bucket, callable $call): mixed
    {
        if ($credential->isThrottled()) {
            throw KsefException::rateLimited((int) max(1, now()->diffInSeconds($credential->throttled_until)));
        }

        $client = KsefClient::for($credential->environment);

        try {
            $this->budget->consume($bucket, $credential->company_id, $credential->environment);

            try {
                return $call($client, $this->authenticator->accessToken($credential));
            } catch (KsefException $e) {
                if ($e->kind !== KsefException::KIND_UNAUTHORIZED || $e->httpStatus !== 401) {
                    throw $e;
                }

                $this->authenticator->invalidateAccessToken($credential);
                $this->budget->consume($bucket, $credential->company_id, $credential->environment);

                return $call($client, $this->authenticator->accessToken($credential));
            }
        } catch (KsefException $e) {
            if ($e->isKsefThrottle()) {
                $credential->forceFill([
                    'throttled_until' => now()->addSeconds($e->retryAfterSeconds ?? 60),
                    'last_error' => $e->getMessage(),
                ])->save();
            }

            throw $e;
        }
    }
}
