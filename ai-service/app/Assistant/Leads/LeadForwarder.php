<?php

namespace App\Assistant\Leads;

use App\Models\Lead;
use Illuminate\Http\Client\Factory as Http;
use Throwable;

/**
 * Sends a booking-form lead to the existing RightAlly endpoint
 * (POST /site/agent_lead), so it lands in agent_leads and goes on to Zapier
 * exactly like a landing-page lead. The message field marks it as coming from
 * the assistant, because the endpoint fixes the source column.
 */
class LeadForwarder
{
    public function __construct(private readonly Http $http, private readonly string $endpoint) {}

    public function forward(Lead $lead, string $reason = ''): bool
    {
        $message = trim('[AI website assistant] '.($reason !== '' ? 'Asked about: '.$reason.'. ' : '')
            .'Consent to calls and texts: '.($lead->consent ? 'yes, at '.$lead->consent_at?->toIso8601String() : 'no').'.');

        try {
            $response = $this->http->acceptJson()->asJson()->timeout(15)
                ->retry(2, 500, throw: false)
                ->post($this->endpoint, [
                    'first_name' => $lead->first_name,
                    'last_name' => $lead->last_name,
                    'email' => $lead->email,
                    'phone' => $lead->phone,
                    'license' => $lead->licensed === null ? '' : ($lead->licensed ? 'Yes' : 'No'),
                    'location' => (string) $lead->location,
                    'message' => $message,
                ]);
            $ok = $response->successful() && $response->json('success') === true;
            $lead->forceFill([
                'forward_status' => $ok ? 'sent' : 'failed',
                'forward_error' => $ok ? null : mb_substr('HTTP '.$response->status().' '.$response->body(), 0, 500),
                'forwarded_at' => $ok ? now() : null,
            ])->save();

            return $ok;
        } catch (Throwable $e) {
            report($e);
            $lead->forceFill(['forward_status' => 'failed', 'forward_error' => mb_substr($e->getMessage(), 0, 500)])->save();

            return false;
        }
    }
}
