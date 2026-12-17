<?php

namespace Tests\Unit;

use App\Support\Text;
use PHPUnit\Framework\TestCase;

class TextTest extends TestCase
{
    public function test_greek_capitals_accents_and_final_sigma_match_each_other(): void
    {
        $this->assertSame(Text::plain('ΠΟΙΟΤΗΤΑ'), Text::plain('ποιότητα'));
        $this->assertSame(Text::plain('Ελένη Καραγιάννης'), Text::plain('ελενη καραγιαννησ'));
        $this->assertStringContainsString(Text::plain('καραγιαν'), Text::plain('Ελένη Καραγιάννης'));
    }

    public function test_latin_accents_are_ignored_too(): void
    {
        $this->assertSame('jose', Text::plain('José'));
    }
}
