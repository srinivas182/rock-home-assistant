<?php

namespace App\Assistant\Masking;

/**
 * Removes names and contact details from data before it is sent to Claude.
 *
 * Structured data (tool results) is masked by field name, so a "buyer_name"
 * column is always masked even if it holds an unusual value. Free text is
 * masked by pattern (emails, phone numbers) and by values already seen in the
 * conversation. Fields that must never reach Claude at all are dropped.
 */
final class Masker
{
    /** Fields removed entirely, whatever their value. */
    private const DROP = [
        'password', 'secure_password', 'ssn', 'ein', 'w9_details', 'token_value', 'session',
        'bank_ac_no', 'routing_number', 'account_number', 'date_of_birth', 'dob', 'card_last4',
        'api_key', 'apikey', 'brokermint_apikey', 'secret', 'otp', 'client_secret', 'tax_no',
        'aadhar_no', 'pan', 'license_id', 'insurance_id', 'beneficiary_contact_info', 'replicatedlink',
    ];

    /** Field name (lower case, without separators) => placeholder kind. */
    private const FIELD_KINDS = [
        'email' => 'EMAIL', 'secondaryemail' => 'EMAIL', 'emailid' => 'EMAIL', 'buyeremail' => 'EMAIL',
        'splitagentemail' => 'EMAIL', 'coupleemail' => 'EMAIL',
        'phone' => 'PHONE', 'altphone' => 'PHONE', 'buyerphone' => 'PHONE', 'mobile' => 'PHONE', 'whatsapp' => 'PHONE',
        'address' => 'ADDRESS', 'buyeraddress' => 'ADDRESS', 'propertysold' => 'ADDRESS', 'line1' => 'ADDRESS',
        'line2' => 'ADDRESS', 'billtoaddress' => 'ADDRESS', 'shiptoaddress' => 'ADDRESS', 'propertyaddress' => 'ADDRESS',
        'buyername' => 'CLIENT', 'sellername' => 'CLIENT', 'clientname' => 'CLIENT', 'customername' => 'CLIENT',
        'coopname' => 'PERSON', 'beneficiaryname' => 'PERSON', 'nomineename' => 'PERSON', 'accountholder' => 'PERSON',
        'name' => 'AGENT', 'fullname' => 'AGENT', 'firstname' => 'AGENT', 'lastname' => 'AGENT', 'agentname' => 'AGENT',
        'membername' => 'AGENT', 'sponsorname' => 'AGENT', 'recruitername' => 'AGENT', 'displayname' => 'AGENT',
        'leadname' => 'LEAD', 'staffname' => 'STAFF',
    ];

    /** @var string[] DROP list with separators removed, for comparison. */
    private array $dropKeys;

    public function __construct()
    {
        $this->dropKeys = array_map(fn ($k) => $this->normaliseKey($k), self::DROP);
    }

    private const EMAIL_RE = '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i';

    private const PHONE_RE = '/(?<!\d)(?:\+?1[\s.\-]?)?\(?\d{3}\)?[\s.\-]?\d{3}[\s.\-]?\d{4}(?!\d)/';

    /**
     * Mask a decoded tool result in place and return it.
     */
    public function maskData(mixed $data, MaskMap $map, ?string $field = null): mixed
    {
        if (is_array($data)) {
            // Join first + last name into one placeholder when both are present.
            $data = $this->mergeNames($data);
            $out = [];
            foreach ($data as $key => $value) {
                $norm = is_string($key) ? $this->normaliseKey($key) : null;
                if ($norm !== null && in_array($norm, $this->dropKeys, true)) {
                    continue;
                }
                $out[$key] = $this->maskData($value, $map, is_string($key) ? $key : $field);
            }

            return $out;
        }

        if (! is_string($data) || trim($data) === '') {
            return $data;
        }

        $kind = $field !== null ? (self::FIELD_KINDS[$this->normaliseKey($field)] ?? null) : null;
        if ($kind !== null) {
            return $map->tokenFor(trim($data), $kind);
        }

        return $this->maskText($data, $map);
    }

    /**
     * Mask free text: known values, then email and phone patterns.
     */
    public function maskText(string $text, MaskMap $map): string
    {
        $text = $map->maskKnownValues($text);
        $text = preg_replace_callback(self::EMAIL_RE, fn ($m) => $map->tokenFor($m[0], 'EMAIL'), $text) ?? $text;

        return preg_replace_callback(self::PHONE_RE, fn ($m) => $map->tokenFor($m[0], 'PHONE'), $text) ?? $text;
    }

    private function mergeNames(array $row): array
    {
        foreach ([['first_name', 'last_name'], ['firstName', 'lastName'], ['name', 'last_name']] as [$first, $last]) {
            if (isset($row[$first], $row[$last]) && is_string($row[$first]) && is_string($row[$last])) {
                $row[$first] = trim($row[$first].' '.$row[$last]);
                unset($row[$last]);
            }
        }

        return $row;
    }

    private function normaliseKey(string $key): string
    {
        return strtolower(str_replace(['_', '-', ' '], '', $key));
    }
}
