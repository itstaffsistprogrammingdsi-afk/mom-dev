<?php

namespace Tests\Unit;

use App\Services\E2ePayloadValidator;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class E2ePayloadValidatorTest extends TestCase
{
    public function test_valid_wrapper_and_material_are_accepted(): void
    {
        $validator = new E2ePayloadValidator;

        $validator->assertWrapper($this->wrapper());

        $material = $validator->validateKeyMaterial($this->material());

        $this->assertSame(60, strlen(base64_decode($material['wrapped_key'], true)));
        $this->assertSame(16, strlen(base64_decode($material['kdf_salt'], true)));
        $this->assertSame(310000, $material['kdf_iterations']);
        $this->assertSame(1, $material['version']);
    }

    public function test_wrapper_with_wrong_nonce_length_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        (new E2ePayloadValidator)->assertWrapper([
            '__mom_e2e' => 1,
            'v' => 1,
            'nonce' => base64_encode('short'),
            'ciphertext' => base64_encode(random_bytes(32)),
        ]);
    }

    public function test_material_below_minimum_iterations_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $material = $this->material();
        $material['kdf_iterations'] = 99999;

        (new E2ePayloadValidator)->validateKeyMaterial($material);
    }

    public function test_wrapper_without_marker_is_not_detected(): void
    {
        $validator = new E2ePayloadValidator;

        $this->assertFalse($validator->looksLikeWrapper([
            'type' => 'doc',
            'content' => [['type' => 'paragraph']],
        ]));
    }

    public function test_plain_content_is_not_a_wrapper(): void
    {
        $validator = new E2ePayloadValidator;

        $validator->assertNotWrapper([
            'type' => 'doc',
            'content' => [['type' => 'paragraph']],
        ]);

        $this->assertTrue($validator->looksLikeWrapper($this->wrapper()));
    }

    public function test_wrapper_is_rejected_when_expected_to_be_plain(): void
    {
        $this->expectException(ValidationException::class);

        (new E2ePayloadValidator)->assertNotWrapper($this->wrapper());
    }

    /**
     * @return array<string, mixed>
     */
    private function wrapper(): array
    {
        return [
            '__mom_e2e' => 1,
            'v' => 1,
            'nonce' => base64_encode(random_bytes(12)),
            'ciphertext' => base64_encode(random_bytes(64)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function material(): array
    {
        return [
            'wrapped_key' => base64_encode(random_bytes(60)),
            'kdf_salt' => base64_encode(random_bytes(16)),
            'kdf_iterations' => 310000,
            'version' => 1,
        ];
    }
}
