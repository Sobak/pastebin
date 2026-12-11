<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Verifies reCAPTCHA Enterprise tokens by creating an assessment
 *
 * @see https://cloud.google.com/recaptcha/docs/create-assessment-website
 */
class RecaptchaService
{
    public function isEnabled(): bool
    {
        return !empty(config('services.recaptcha.key'))
            && !empty(config('services.recaptcha.project_id'))
            && !empty(config('services.recaptcha.api_key'));
    }

    public function verify(?string $token, string $expectedAction): bool
    {
        if (!$this->isEnabled()) {
            return true;
        }

        if (empty($token)) {
            return false;
        }

        $url = sprintf(
            'https://recaptchaenterprise.googleapis.com/v1/projects/%s/assessments',
            urlencode(config('services.recaptcha.project_id'))
        );

        try {
            $response = Http::timeout(5)
                ->withQueryParameters(['key' => config('services.recaptcha.api_key')])
                ->post($url, [
                    'event' => [
                        'token' => $token,
                        'expectedAction' => $expectedAction,
                        'siteKey' => config('services.recaptcha.key'),
                    ],
                ]);
        } catch (Throwable $e) {
            // Don't lock everyone out just because Google is unreachable
            Log::warning('reCAPTCHA assessment request failed', ['exception' => $e->getMessage()]);

            return true;
        }

        if (!$response->successful()) {
            Log::warning('reCAPTCHA assessment returned an error', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            return true;
        }

        if ($response->json('tokenProperties.valid') !== true) {
            return false;
        }

        if ($response->json('tokenProperties.action') !== $expectedAction) {
            return false;
        }

        $score = (float) $response->json('riskAnalysis.score', 0.0);

        return $score >= (float) config('services.recaptcha.score_threshold');
    }
}
