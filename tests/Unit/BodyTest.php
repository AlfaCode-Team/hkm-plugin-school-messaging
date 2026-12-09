<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolMessaging\Domain\Messaging\Body;

final class BodyTest extends TestCase
{
    #[Test]
    public function the_raw_text_parameter_is_marked_sensitive(): void
    {
        // Measured on PHP 8.5.12: without the attribute a stack trace carries the
        // whole body. The sweep covers `$text`; this covers the `$raw` it cannot.
        $param = (new \ReflectionMethod(Body::class, 'from'))->getParameters()[0];

        $this->assertCount(1, $param->getAttributes(\SensitiveParameter::class));
    }

    #[Test]
    public function the_text_is_trimmed_and_kept(): void
    {
        $this->assertSame('Bonjour', Body::from("  Bonjour \n")->text);
    }

    #[Test]
    public function an_empty_or_blank_body_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('vide');
        Body::from("   \t ");
    }

    #[Test]
    public function the_limit_is_4000_characters_not_bytes(): void
    {
        // 'é' is two bytes. 4000 of them is 8000 bytes and still legal: the
        // Firestore rule counts characters (`request.resource.data.text.size()`).
        $this->assertSame(4000, Body::from(str_repeat('é', 4000))->length());
    }

    #[Test]
    public function one_character_over_the_limit_is_refused_and_the_refusal_names_the_length(): void
    {
        try {
            Body::from(str_repeat('a', 4001));
            $this->fail('expected a refusal');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('4001', $e->getMessage());
            $this->assertStringNotContainsString(str_repeat('a', 20), $e->getMessage());
        }
    }

    #[Test]
    public function invalid_utf8_is_refused_without_echoing_it(): void
    {
        $bad = "ok \xC3\x28 ok";

        try {
            Body::from($bad);
            $this->fail('expected a refusal');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('UTF-8', $e->getMessage());
            $this->assertStringNotContainsString('ok', $e->getMessage());
        }
    }
}
