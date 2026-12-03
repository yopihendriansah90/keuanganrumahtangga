<?php

namespace Tests\Feature;

use App\Services\DraftExtractor;
use Laravel\Ai\AnonymousAgent;
use Laravel\Ai\Prompts\AgentPrompt;
use RuntimeException;
use Tests\TestCase;

class DraftExtractorTest extends TestCase
{
    public function test_note_text_normalizes_supported_rupiah_suffixes(): void
    {
        AnonymousAgent::fake(fn () => '{"status":"ok","kind":"expense","amount":50,"description":"Bubur","category":"Makan"}');
        $extractor = app(DraftExtractor::class);
        foreach (['50.000', '50ribu', '50rb', '50k', '50K'] as $amount) {
            $this->assertSame(50000, $extractor->extract('beli makan bubur bareng istri '.$amount, null)['amount']);
        }
    }

    public function test_receipts_are_sent_as_image_attachments_and_unreadable_responses_fail(): void
    {
        AnonymousAgent::fake([
            '{"status":"ok","kind":"expense","amount":95000,"description":"Beras dan sayur","store":"Toko","receipt_date":"2026-11-26"}',
            '{"status":"unreadable"}',
        ]);
        $extractor = app(DraftExtractor::class);
        $receipt = $extractor->extract(null, "\xFF\xD8\xFF");
        $this->assertSame(95000, $receipt['amount']);
        $this->assertSame('2026-11-26', $receipt['receipt_date']);
        AnonymousAgent::assertPrompted(fn (AgentPrompt $prompt) => count($prompt->attachments) === 1);
        $this->expectException(RuntimeException::class);
        $extractor->extract(null, "\xFF\xD8\xFF");
    }
}
