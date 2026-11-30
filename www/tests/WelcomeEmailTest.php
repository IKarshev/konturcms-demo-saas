<?php

namespace App\Tests;

use App\Demo\WelcomeEmail;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final class WelcomeEmailTest extends TestCase
{
    public function testCredentialsAndSafeHtmlAreSentToApplicantsEmail(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())->method('send')->with(self::callback(function (Email $email): bool {
            self::assertSame('client@example.com', $email->getTo()[0]->getAddress());
            self::assertStringContainsString('https://demo1.example.com/admin/login', $email->getHtmlBody());
            self::assertStringContainsString('demo-admin', $email->getTextBody());
            self::assertStringContainsString('<secret>', $email->getTextBody());
            self::assertStringContainsString('&lt;secret&gt;', $email->getHtmlBody());
            self::assertStringNotContainsString('<secret>', $email->getHtmlBody());
            return true;
        }));
        (new WelcomeEmail($mailer, 'demo@example.com'))->send('client@example.com', 'https://demo1.example.com', 'demo-admin', '<secret>');
    }
}
