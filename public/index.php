<?php

declare(strict_types=1);

use App\Analytics\PageViews;
use App\Core\Router;
use App\Core\View;
use App\Core\Database;
use App\Forms\InquiryForms;
use App\Forms\InquiryReference;
use App\Invoice\InvoiceData;
use App\Invoice\InvoicePdf;
use App\Invoice\InvoiceRepository;
use App\Invoice\InvoiceService;
use App\Mail\InquiryMailer;
use App\Mail\InvoiceMailer;
use App\Core\Environment;
use App\Security\AdminAuth;
use App\Security\RateLimiter;

/**
 * Resolve the non-public application directory.
 *
 * Local development uses the repository parent of /public. On cPanel, copy
 * only /public into the domain document root and provide the repository path
 * through public/runtime-config.php or the PJE_APP_ROOT environment variable.
 */
function projectRoot(): string
{
    $candidates = [dirname(__DIR__)];
    $runtimeConfig = __DIR__ . '/runtime-config.php';

    if (is_file($runtimeConfig)) {
        $config = require $runtimeConfig;

        if (is_array($config) && is_string($config['app_root'] ?? null)) {
            $candidates[] = $config['app_root'];
        }
    }

    $environmentRoot = getenv('PJE_APP_ROOT');
    if (is_string($environmentRoot) && $environmentRoot !== '') {
        $candidates[] = $environmentRoot;
    }

    $documentRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
    if (is_string($documentRoot) && $documentRoot !== '') {
        // Standard cPanel layout: /home/ACCOUNT/public_html/DOMAIN.
        $accountRoot = dirname(dirname($documentRoot));
        $candidates[] = $accountRoot . '/repositories/private-jet-executive-web';
    }

    foreach ($candidates as $candidate) {
        $resolved = realpath($candidate);

        if ($resolved !== false && is_file($resolved . '/app/Core/Router.php')) {
            return $resolved;
        }
    }

    throw new RuntimeException('Application root could not be resolved.');
}

try {
    $projectRoot = projectRoot();
} catch (RuntimeException $exception) {
    error_log('PrivateJetExecutive application root is unavailable.');
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    exit('Service temporarily unavailable.');
}

require $projectRoot . '/app/Core/Router.php';
require $projectRoot . '/app/Core/Database.php';
require $projectRoot . '/app/Core/StructuredData.php';
require $projectRoot . '/app/Core/View.php';
require $projectRoot . '/app/Core/Environment.php';
require $projectRoot . '/app/Forms/InquiryForms.php';
require $projectRoot . '/app/Forms/InquiryReference.php';
require $projectRoot . '/app/Mail/InquiryMailer.php';
require $projectRoot . '/app/Mail/InvoiceMailer.php';
require $projectRoot . '/app/Security/AdminAuth.php';
require $projectRoot . '/app/Security/RateLimiter.php';
require $projectRoot . '/app/Analytics/PageViews.php';
require $projectRoot . '/app/Analytics/GeoCountry.php';
require $projectRoot . '/app/Invoice/InvoiceData.php';
require $projectRoot . '/app/Invoice/InvoiceRepository.php';
require $projectRoot . '/app/Invoice/InvoiceService.php';
require $projectRoot . '/app/Invoice/InvoicePdf.php';

date_default_timezone_set('Asia/Jakarta');
Environment::load($projectRoot);

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), geolocation=(), microphone=()');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: https://flagcdn.com; style-src 'self' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; script-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");

if (in_array(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), ['/api/airports', '/api/airports.php'], true)) {
    require $projectRoot . '/app/Api/airports.php';
    exit;
}

$router = new Router([
    '/' => 'home',
    '/private-charter' => 'private-charter',
    '/services' => 'services',
    '/service' => 'services',
    '/destinations' => 'destinations',
    '/about' => 'about',
    '/contact' => 'contact',
    '/privacy' => 'privacy',
    '/terms' => 'terms',
    '/cookie-policy' => 'cookie-policy',
    '/admin/invoices' => 'admin-invoices',
]);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$page = $router->resolve($path);

$formName = match ($page) {
    'private-charter' => 'charter',
    'contact' => 'contact',
    default => null,
};
$formState = ['errors' => [], 'old' => [], 'notice' => null, 'submitted' => false, 'ready' => false];
$csrfToken = '';
$captchaQuestion = '';

if ($formName !== null) {
    InquiryForms::startSession();
    $csrfToken = InquiryForms::csrfToken();

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $formState = InquiryForms::process($formName, $_POST);

        if ($formState['ready'] === true) {
            if (InquiryForms::isDuplicateSubmission($formName, $formState['old'])) {
                $formState['notice'] = 'We have already received this enquiry. Our team will be in touch shortly.';
            } else {
                try {
                    $reference = InquiryReference::generate($formName);
                    InquiryMailer::send($formName, $formState['old'], $reference);
                    InquiryForms::rememberSubmission($formName, $formState['old']);
                    InquiryForms::flashSuccess($formName, $reference);
                    header('Location: ' . $path, true, 303);
                    exit;
                } catch (Throwable $exception) {
                    error_log('Inquiry email delivery failed: ' . $exception->getMessage());
                    $formState['errors']['_form'] = 'We could not send your enquiry at this time. Please email charter@privatejetexecutive.com directly.';
                }
            }
        }
    } else {
        $reference = InquiryForms::consumeFlash($formName);
        if ($reference !== null) {
            $label = $formName === 'charter' ? 'charter inquiry' : 'message';
            $formState['notice'] = 'Your ' . $label . ' has been received. Reference: ' . $reference . '. A confirmation has been sent to your email address.';
        }
    }

    $captchaQuestion = InquiryForms::captcha($formName)['question'];
}

$adminState = ['authenticated' => false, 'errors' => [], 'notice' => null, 'values' => [], 'csrfToken' => '', 'invoiceRequestToken' => '', 'invoices' => [], 'tab' => 'create', 'historyFilters' => [], 'stats' => null];
if ($page === 'admin-invoices') {
    header('Cache-Control: no-store, private');
    AdminAuth::start();
    $adminState['authenticated'] = AdminAuth::isAuthenticated();
    $adminState['tab'] = in_array($_GET['tab'] ?? '', ['history', 'stats'], true) ? (string) $_GET['tab'] : 'create';

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $action = (string) ($_POST['admin_action'] ?? '');
        if ($action === 'logout' && AdminAuth::verifyCsrf((string) ($_POST['csrf_token'] ?? ''))) {
            AdminAuth::logout();
            header('Location: /admin/invoices', true, 303);
            exit;
        }
        if ($action === 'login') {
            if (!AdminAuth::verifyCsrf((string) ($_POST['csrf_token'] ?? ''))) {
                $adminState['errors']['_form'] = 'Your session has expired. Please try again.';
            } else {
                try {
                    if (RateLimiter::hit('admin_login', [[10, 900]])) {
                        $adminState['errors']['_form'] = 'Too many failed sign-in attempts. Please wait 15 minutes and try again.';
                    } elseif (!AdminAuth::attempt(trim((string) ($_POST['username'] ?? '')), (string) ($_POST['password'] ?? ''))) {
                        $adminState['errors']['_form'] = 'Invalid login details.';
                    } else {
                        RateLimiter::clear('admin_login');
                        header('Location: /admin/invoices', true, 303);
                        exit;
                    }
                } catch (Throwable $exception) {
                    error_log('Admin login unavailable: ' . $exception->getMessage());
                    $adminState['errors']['_form'] = 'Sign-in is temporarily unavailable. Please try again later.';
                }
            }
            $adminState['authenticated'] = AdminAuth::isAuthenticated();
        }
        if ($action === 'create' && $adminState['authenticated']) {
            if (!AdminAuth::verifyCsrf((string) ($_POST['csrf_token'] ?? ''))) {
                $adminState['errors']['_form'] = 'Your session has expired. Please refresh and try again.';
            } else {
                $validated = InvoiceData::validate($_POST);
                $adminState['values'] = $validated['values'];
                $adminState['errors'] = $validated['errors'];
                if ($validated['errors'] === []) {
                    if (!AdminAuth::consumeInvoiceRequestToken((string) ($_POST['invoice_request_token'] ?? ''))) {
                        $adminState['errors']['_form'] = 'This invoice request has already been processed. Refresh the page before creating another invoice.';
                    } else {
                        try {
                            $repository = new InvoiceRepository(Database::connect());
                            $invoice = (new InvoiceService($repository))->create($validated['values']);
                            InvoiceMailer::send($invoice, InvoicePdf::render($invoice));
                            $_SESSION['admin_notice'] = 'Invoice ' . $invoice['invoice_number'] . ' was created and emailed to ' . $invoice['recipient_email'] . '.';
                            header('Location: /admin/invoices?tab=history', true, 303);
                            exit;
                        } catch (Throwable $exception) {
                            error_log('Invoice generation failed: ' . $exception->getMessage());
                            $adminState['errors']['_form'] = isset($invoice) ? 'Invoice ' . $invoice['invoice_number'] . ' was recorded, but the PDF or email failed. Use Download or Resend in Recent invoices instead of creating it again.' : 'The invoice could not be generated. Please verify the database and PDF configuration.';
                        }
                    }
                }
            }
        }
        if (($action === 'download' || $action === 'resend') && $adminState['authenticated']) {
            if (!AdminAuth::verifyCsrf((string) ($_POST['csrf_token'] ?? ''))) {
                $adminState['errors']['_form'] = 'Your session has expired. Please refresh and try again.';
            } else {
                try {
                    $invoice = (new InvoiceRepository(Database::connect()))->find((string) ($_POST['invoice_number'] ?? ''))
                        ?? throw new RuntimeException('Invoice not found.');
                    $pdf = InvoicePdf::render($invoice);
                    if ($action === 'download') {
                        header('Content-Type: application/pdf');
                        header('Content-Disposition: attachment; filename="' . str_replace(['#', '/'], ['', '-'], (string) $invoice['invoice_number']) . '.pdf"');
                        header('Content-Length: ' . strlen($pdf));
                        echo $pdf;
                        exit;
                    }
                    InvoiceMailer::send($invoice, $pdf);
                    $_SESSION['admin_notice'] = 'Invoice ' . $invoice['invoice_number'] . ' was emailed again to ' . $invoice['recipient_email'] . '.';
                    header('Location: /admin/invoices?tab=history', true, 303);
                    exit;
                } catch (Throwable $exception) {
                    error_log('Invoice ' . $action . ' failed: ' . $exception->getMessage());
                    $adminState['errors']['_form'] = $action === 'download' ? 'The invoice PDF could not be generated.' : 'The invoice email could not be delivered. Please verify the SMTP configuration.';
                }
            }
        }
    }

    if ($adminState['authenticated']) {
        $adminState['notice'] = $_SESSION['admin_notice'] ?? null;
        unset($_SESSION['admin_notice']);
    }

    if ($adminState['authenticated'] && $adminState['tab'] === 'history') {
        try {
            $sort = (string) ($_GET['sort'] ?? 'generated_at');
            $direction = (string) ($_GET['direction'] ?? 'desc');
            $dateField = (string) ($_GET['date_field'] ?? 'generated_at');
            $from = (string) ($_GET['from'] ?? '');
            $to = (string) ($_GET['to'] ?? '');
            $validDate = static fn (string $value): ?string => preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : null;
            $filters = [
                'sort' => $sort === 'due_at' ? 'due_at' : 'generated_at',
                'direction' => $direction === 'asc' ? 'asc' : 'desc',
                'date_field' => $dateField === 'due_at' ? 'due_at' : 'generated_at',
                'from' => $validDate($from),
                'to' => $validDate($to),
            ];
            if ($filters['from'] !== null && $filters['to'] !== null && $filters['from'] > $filters['to']) throw new \RuntimeException('The date range is invalid.');
            $adminState['historyFilters'] = $filters;
            $adminState['invoices'] = (new InvoiceRepository(Database::connect()))->search($filters['sort'], $filters['direction'], $filters['date_field'], $filters['from'], $filters['to']);
        } catch (Throwable $exception) {
            error_log('Invoice history failed: ' . $exception->getMessage());
            $adminState['errors']['_form'] ??= 'Invoice history is unavailable. Verify the database configuration and date range.';
        }
    }
    if ($adminState['authenticated'] && $adminState['tab'] === 'stats') {
        try {
            $adminState['stats'] = (new PageViews(Database::connect()))->summary(30);
        } catch (Throwable $exception) {
            error_log('Visitor statistics failed: ' . $exception->getMessage());
            $adminState['errors']['_form'] ??= 'Visitor statistics are unavailable. Verify the database configuration.';
        }
    }
    $adminState['csrfToken'] = AdminAuth::csrfToken();
    $adminState['invoiceRequestToken'] = AdminAuth::invoiceRequestToken();
}

if ($page === 'not-found') {
    http_response_code(404);
} elseif ($page !== 'admin-invoices' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    try {
        (new PageViews(Database::connect()))->record($page);
    } catch (Throwable $exception) {
        // Statistics must never break a page.
        error_log('Page view not recorded: ' . $exception->getMessage());
    }
}

$pageData = match ($page) {
    'home' => [
        'pageTitle' => 'Private Aviation, Redefined',
        'metaDescription' => 'Private charter solutions from Indonesia to destinations worldwide.',
        'canonicalPath' => '/',
    ],
    'not-found' => [
        'pageTitle' => 'Page Not Found',
        'metaDescription' => 'The requested page could not be found.',
        'canonicalPath' => $path,
    ],
    'private-charter' => [
        'pageTitle' => 'Private Charter',
        'metaDescription' => 'Tailored private aircraft charter solutions from Indonesia to destinations worldwide.',
        'canonicalPath' => '/private-charter',
    ],
    'services' => [
        'pageTitle' => 'Aviation Services',
        'metaDescription' => 'Private charter solutions for leisure, corporate, group, medical and specialised travel requirements.',
        'canonicalPath' => '/services',
    ],
    'destinations' => [
        'pageTitle' => 'Global Destinations',
        'metaDescription' => 'Private charter solutions connecting Indonesia with destinations across the world.',
        'canonicalPath' => '/destinations',
    ],
    'about' => [
        'pageTitle' => 'About Us',
        'metaDescription' => 'An Indonesia-based private aviation service with a global outlook and personal approach.',
        'canonicalPath' => '/about',
    ],
    'contact' => [
        'pageTitle' => 'Contact Our Team',
        'metaDescription' => 'Speak with the Private Jet Executive team about your private charter requirements.',
        'canonicalPath' => '/contact',
    ],
    'privacy' => [
        'pageTitle' => 'Privacy Policy',
        'metaDescription' => 'How Private Jet Executive collects, uses and protects personal information.',
        'canonicalPath' => '/privacy',
    ],
    'terms' => [
        'pageTitle' => 'Terms of Use',
        'metaDescription' => 'Terms governing use of the Private Jet Executive website and charter enquiries.',
        'canonicalPath' => '/terms',
    ],
    'cookie-policy' => [
        'pageTitle' => 'Cookie Policy',
        'metaDescription' => 'How Private Jet Executive uses essential cookies on this website.',
        'canonicalPath' => '/cookie-policy',
    ],
    'admin-invoices' => [
        'pageTitle' => 'Invoice Administration',
        'metaDescription' => 'Secure invoice administration.',
        'canonicalPath' => '/admin/invoices',
    ],
    default => [
        'pageTitle' => 'Private Jet Executive',
        'metaDescription' => 'Private charter solutions from Indonesia to destinations worldwide.',
        'canonicalPath' => $path,
    ],
};

View::render($page, $pageData + [
    'formState' => $formState,
    'csrfToken' => $csrfToken,
    'captchaQuestion' => $captchaQuestion,
    'adminState' => $adminState,
]);
