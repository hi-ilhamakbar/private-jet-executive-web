<?php

declare(strict_types=1);

// Plain assert-based checks for money, dates and form rules. Run: php tests/run.php

$root = dirname(__DIR__);
require $root . '/app/Invoice/InvoiceData.php';
require $root . '/app/Invoice/InvoiceRepository.php';
require $root . '/app/Invoice/InvoiceService.php';
require $root . '/app/Security/RateLimiter.php';
require $root . '/app/Forms/InquiryForms.php';

use App\Forms\InquiryForms;
use App\Invoice\InvoiceData;
use App\Invoice\InvoiceService;

$failures = 0;
function check(string $name, bool $ok): void
{
    global $failures;
    echo ($ok ? 'ok   ' : 'FAIL ') . $name . PHP_EOL;
    $failures += $ok ? 0 : 1;
}

$future = (new DateTimeImmutable('+7 days', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
$invoice = static fn (string $amount, array $extra = []): array => InvoiceData::validate($extra + [
    'invoice_recipient' => 'Test', 'recipient_email' => 'a@example.com', 'journey_type' => 'one_way', 'route' => 'CGK - SIN',
    'outbound_at' => $future . 'T10:00', 'aircraft_type' => 'Jet', 'capacity' => '8', 'total_amount' => $amount,
]);

check('amount 1,250.50 is 125050 cents', $invoice('1,250.50')['values']['total_cents'] === '125050');
check('amount 100 is 10000 cents', $invoice('100')['values']['total_cents'] === '10000');
check('amount 100.000 is rejected', isset($invoice('100.000')['errors']['total_amount']));
check('amount 1.250.000 is rejected', isset($invoice('1.250.000')['errors']['total_amount']));
check('amount 0 is rejected', isset($invoice('0')['errors']['total_amount']));
check('return before outbound is rejected', isset($invoice('100', ['journey_type' => 'return', 'return_at' => $future . 'T08:00'])['errors']['return_at']));

check('words with cents', InvoiceData::words(125050) === 'One Thousand Two Hundred Fifty US Dollars and Fifty Cents Only');
check('words whole dollars', InvoiceData::words(10000) === 'One Hundred US Dollars Only');

$jakarta = new DateTimeZone('Asia/Jakarta');
$due = static fn (string $date, string $flight = '2027-01-15 10:00'): string => InvoiceService::dueAt(new DateTimeImmutable($date . ' 10:00', $jakarta), new DateTimeImmutable($flight, $jakarta))->format('D Y-m-d H:i');
check('Thursday is due Friday', $due('2026-12-17') === 'Fri 2026-12-18 10:00');
check('Friday is due Monday', $due('2026-12-18') === 'Mon 2026-12-21 10:00');
check('Saturday is due Monday', $due('2026-12-19') === 'Mon 2026-12-21 10:00');
check('Friday with a Sunday flight is due Saturday', $due('2026-12-18', '2026-12-20 09:00') === 'Sat 2026-12-19 10:00');
check('Saturday with a Saturday-evening flight is due at take-off', $due('2026-12-19', '2026-12-19 18:00') === 'Sat 2026-12-19 18:00');

$charter = new ReflectionMethod(InquiryForms::class, 'validateCharter');
$trip = static fn (string $out, string $back): array => $charter->invoke(null, [
    'full_name' => 'Test', 'email' => 'a@example.com', 'country_code' => '+62', 'phone' => '81234567', 'journey_type' => 'return',
    'departure' => 'CGK', 'arrival' => 'SIN', 'departure_date' => $future, 'departure_time' => $out, 'return_date' => $future,
    'return_time' => $back, 'adults' => '1', 'children' => '0', 'infants' => '0', 'notes' => '',
]);
check('same-day return earlier than departure is rejected', isset($trip('20:00', '08:00')['return_time']));
check('same-day return later than departure is accepted', $trip('08:00', '20:00') === []);

exit($failures === 0 ? 0 : 1);
