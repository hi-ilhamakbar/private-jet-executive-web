<?php

declare(strict_types=1);

namespace App\Invoice;

final class InvoiceService
{
    public function __construct(private InvoiceRepository $repository) {}

    /** @param array<string, string> $values
     * @return array<string, mixed>
     */
    public function create(array $values): array
    {
        $generatedAt = new \DateTimeImmutable('now', new \DateTimeZone('Asia/Jakarta'));
        $dueAt = self::dueAt($generatedAt, new \DateTimeImmutable($values['outbound_at'], new \DateTimeZone('Asia/Jakarta')));
        $datePrefix = $generatedAt->format('ymd');
        $epochSeed = time() % 100000;

        for ($attempt = 0; $attempt < 100; $attempt++) {
            $suffix = str_pad((string) (($epochSeed + $attempt) % 100000), 5, '0', STR_PAD_LEFT);
            $number = '#INV/' . $datePrefix . '/' . $suffix;

            try {
                return $this->repository->create($number, $values, $generatedAt, $dueAt);
            } catch (\PDOException $exception) {
                if ($exception->getCode() !== '23000') throw $exception;
            }
        }

        throw new \RuntimeException('Unable to allocate a unique invoice number.');
    }

    public static function dueAt(\DateTimeImmutable $generatedAt, \DateTimeImmutable $outboundAt): \DateTimeImmutable
    {
        // Payment is due in 24 hours; Friday and Saturday invoices roll to Monday so bank transfers can clear.
        $dueAt = match ($generatedAt->format('N')) {
            '5' => $generatedAt->modify('+3 days'),
            '6' => $generatedAt->modify('+2 days'),
            default => $generatedAt->modify('+1 day'),
        };

        // A flight before that date (e.g. on the weekend) keeps the plain 24 hours, and payment is never due after take-off.
        // The flight time is local to its airport; 7 hours before it is before take-off for every time zone up to UTC+14.
        $latest = $outboundAt->modify('-7 hours');
        if ($latest < $dueAt) {
            $dueAt = min($generatedAt->modify('+1 day'), max($generatedAt, $latest));
        }

        return $dueAt;
    }
}
