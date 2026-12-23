<?php

namespace Tests\Unit;

use App\Assistant\Masking\Masker;
use App\Assistant\Masking\MaskMap;
use PHPUnit\Framework\TestCase;

class MaskerTest extends TestCase
{
    public function test_names_and_contacts_are_replaced_by_field_name(): void
    {
        $map = new MaskMap;
        $out = (new Masker)->maskData([
            'items' => [
                ['name' => 'Daniel', 'last_name' => 'Reyes', 'email' => 'daniel@example.com', 'phone' => '713-555-0101', 'earnings' => 412.8],
                ['buyer_name' => 'Ann Smith', 'property_sold' => '12 Oak St', 'property_price' => '450000'],
            ],
        ], $map);

        $this->assertSame('AGENT_1', $out['items'][0]['name']);
        $this->assertArrayNotHasKey('last_name', $out['items'][0]);
        $this->assertSame('EMAIL_1', $out['items'][0]['email']);
        $this->assertSame('PHONE_1', $out['items'][0]['phone']);
        $this->assertSame(412.8, $out['items'][0]['earnings']);
        $this->assertSame('CLIENT_1', $out['items'][1]['buyer_name']);
        $this->assertSame('ADDRESS_1', $out['items'][1]['property_sold']);
        $this->assertSame('450000', $out['items'][1]['property_price']);
    }

    public function test_secret_fields_are_dropped_entirely(): void
    {
        $out = (new Masker)->maskData(['ssn' => '123-45-6789', 'bank_ac_no' => '999', 'secure_password' => 'x', 'status' => 'Active'], new MaskMap);

        $this->assertSame(['status' => 'Active'], $out);
    }

    public function test_free_text_emails_phones_and_known_names_are_masked(): void
    {
        $map = new MaskMap;
        $map->tokenFor('Daniel Reyes', 'AGENT');
        $text = (new Masker)->maskText('Did Daniel Reyes call (713) 555-0101 or email dr@example.com?', $map);

        $this->assertSame('Did AGENT_1 call PHONE_1 or email EMAIL_1?', $text);
    }

    public function test_unmask_restores_real_values_and_survives_serialisation(): void
    {
        $map = new MaskMap;
        $token = $map->tokenFor('Maria Lopez', 'AGENT');
        $restored = MaskMap::fromArray(json_decode(json_encode($map->toArray()), true));

        $this->assertSame('AGENT_1', $token);
        $this->assertSame('Maria Lopez earned $10.', $restored->unmask('AGENT_1 earned $10.'));
        $this->assertSame('AGENT_9 is unknown', $restored->unmask('AGENT_9 is unknown'));
    }

    public function test_same_value_gets_the_same_placeholder(): void
    {
        $map = new MaskMap;
        $this->assertSame($map->tokenFor('Kevin Wu', 'AGENT'), $map->tokenFor('kevin  wu', 'AGENT'));
    }
}
