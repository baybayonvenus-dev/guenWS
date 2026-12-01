<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/booking.php';

/** Strips CR, LF and NUL bytes from single-line email headers and subjects. */
function sanitize_mail_header(string $value): string
{
    return trim((string) preg_replace('/[\r\n\0]+/', ' ', $value));
}

/**
 * Validates and normalizes an explicitly configured public site base URL.
 * Rejects relative paths, credentials, queries, fragments, localhost and private/reserved IPs.
 */
function normalize_trusted_site_url(string $url): ?string
{
    $url = trim($url);
    if ($url === '' || preg_match('/[\s\x00-\x1f\x7f]/', $url) === 1) {
        return null;
    }
    $parts = parse_url($url);
    if (!is_array($parts)) {
        return null;
    }
    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    if (!in_array($scheme, ['http', 'https'], true)) {
        return null;
    }
    if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
        return null;
    }
    $host = strtolower((string) ($parts['host'] ?? ''));
    if ($host === '') {
        return null;
    }
    $ipCandidate = trim($host, '[]');
    if (
        $host === 'localhost'
        || substr($host, -10) === '.localhost'
        || substr($host, -6) === '.local'
        || $host === '0.0.0.0'
    ) {
        return null;
    }
    if (filter_var($ipCandidate, FILTER_VALIDATE_IP) !== false) {
        if (filter_var($ipCandidate, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return null;
        }
    } elseif (strpos($host, '.') === false) {
        return null;
    }

    $portPart = '';
    if (isset($parts['port'])) {
        $port = (int) $parts['port'];
        if ($port < 1 || $port > 65535) {
            return null;
        }
        $portPart = ':' . $port;
    }

    $path = rtrim((string) ($parts['path'] ?? ''), '/');
    if ($path !== '' && strpos($path, '//') !== false) {
        return null;
    }

    $normalized = $scheme . '://' . $host . $portPart . $path;
    return filter_var($normalized, FILTER_VALIDATE_URL) !== false ? $normalized : null;
}

/**
 * Returns the trusted public base URL from LAGALAG_SITE_URL or mail config's optional site_url.
 * In MAIL_OUTBOX test mode, private config/mail.php is never read.
 */
function trusted_site_url(?string $override = null): ?string
{
    if ($override !== null) {
        return normalize_trusted_site_url($override);
    }
    $env = getenv('LAGALAG_SITE_URL');
    if (is_string($env) && trim($env) !== '') {
        return normalize_trusted_site_url($env);
    }
    if (!defined('MAIL_OUTBOX') && function_exists('mail_config')) {
        $configUrl = mail_config()['site_url'] ?? '';
        if (is_string($configUrl) && trim($configUrl) !== '') {
            return normalize_trusted_site_url($configUrl);
        }
    }
    return null;
}

/**
 * Branded emerald/ivory HTML email shell (table-based, inline-styled, no external assets).
 *
 * @param array{
 *   badge?:string,
 *   badge_bg?:string,
 *   badge_border?:string,
 *   badge_color?:string,
 *   preheader?:string,
 *   subject?:string,
 *   footer_note?:string
 * } $options
 */
function email_layout(string $title, string $bodyHtml, array $options = []): string
{
    $docTitle = h((string) ($options['subject'] ?? $title));
    $preheader = trim((string) ($options['preheader'] ?? ''));
    $badge = trim((string) ($options['badge'] ?? ''));
    $badgeBg = (string) ($options['badge_bg'] ?? '#ecfdf5');
    $badgeBorder = (string) ($options['badge_border'] ?? '#a7f3d0');
    $badgeColor = (string) ($options['badge_color'] ?? '#065f46');
    $footerNote = trim((string) ($options['footer_note'] ?? 'Automated resort update'));

    $preheaderHtml = $preheader === ''
        ? ''
        : '<div style="display:none;max-height:0;overflow:hidden;font-size:1px;line-height:1px;color:#f3f5eb;">' . h($preheader) . '</div>';

    $safeBadge = h($badge);
    $badgeHtml = $badge === '' ? '' : <<<HTML
              <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 14px 0;">
                <tr>
                  <td style="background-color:{$badgeBg};border:1px solid {$badgeBorder};border-radius:999px;padding:5px 12px;font-family:Arial,Helvetica,sans-serif;font-size:11px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:{$badgeColor};">
                    {$safeBadge}
                  </td>
                </tr>
              </table>
HTML;

    $safeTitle = h($title);
    $safeFooterNote = h($footerNote);

    return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>{$docTitle}</title>
</head>
<body style="margin:0;padding:0;background-color:#f3f5eb;font-family:Arial,Helvetica,sans-serif;color:#10291f;">
  {$preheaderHtml}
  <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;background-color:#f3f5eb;margin:0;padding:0;">
    <tr>
      <td align="center" style="padding:28px 14px;">
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="max-width:580px;width:100%;background-color:#ffffff;border:1px solid #d7e4dc;border-radius:16px;overflow:hidden;border-collapse:separate;">
          <tr>
            <td style="background-color:#064e3b;padding:22px 28px;border-bottom:3px solid #10b981;">
              <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;">
                <tr>
                  <td align="left" valign="middle">
                    <div style="font-family:Arial,Helvetica,sans-serif;font-size:21px;font-weight:800;font-style:italic;letter-spacing:0.06em;line-height:1.1;color:#ffffff;">LAGALAG</div>
                    <div style="font-family:Arial,Helvetica,sans-serif;font-size:10px;font-weight:700;letter-spacing:0.26em;text-transform:uppercase;color:#a7f3d0;margin-top:4px;">Mountain Resort</div>
                  </td>
                  <td align="right" valign="middle" style="font-family:Arial,Helvetica,sans-serif;font-size:11px;font-weight:600;letter-spacing:0.12em;text-transform:uppercase;color:#6ee7b7;">
                    Hamtic, Antique
                  </td>
                </tr>
              </table>
            </td>
          </tr>
          <tr>
            <td style="padding:28px 28px 26px;background-color:#ffffff;">
              {$badgeHtml}
              <h1 style="margin:0 0 12px 0;font-family:Georgia,'Times New Roman',serif;font-size:24px;line-height:1.25;font-weight:700;color:#064e3b;">{$safeTitle}</h1>
              {$bodyHtml}
            </td>
          </tr>
          <tr>
            <td style="background-color:#faf8f2;border-top:1px solid #e4ece7;padding:18px 28px;">
              <p style="margin:0 0 4px 0;font-family:Arial,Helvetica,sans-serif;font-size:12px;font-weight:700;color:#064e3b;">Lagalag Mountain Resort</p>
              <p style="margin:0;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.5;color:#52655d;">Bongbongan II, Hamtic, Antique · {$safeFooterNote}</p>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;
}

/**
 * Pure builder for account verification and password reset OTP emails.
 *
 * @return array{subject:string, html:string, text:string}
 */
function build_code_email(array $guest, string $code, string $purpose): array
{
    $isReset = $purpose === 'reset';
    $minutes = defined('CODE_MINUTES') ? (int) CODE_MINUTES : 10;
    $rawName = trim((string) ($guest['name'] ?? ''));
    $firstName = $rawName !== '' ? (explode(' ', $rawName)[0] ?: 'Guest') : 'Guest';
    $safeFirst = h($firstName);
    $safeCode = h($code);

    if ($isReset) {
        $badge = 'Password Reset';
        $badgeBg = '#fffbeb';
        $badgeBorder = '#fde68a';
        $badgeColor = '#92400e';
        $subject = sanitize_mail_header("{$code} — Reset your Lagalag Mountain Resort password");
        $title = "Hi {$firstName}, reset your password";
        $preheader = "Use code {$code} to reset your password. Expires in {$minutes} minutes.";
        $intro = 'Enter this 6-digit password reset code to choose a new password for your Lagalag Mountain Resort account.';
        $codeLabel = 'PASSWORD RESET CODE';
        $securityNote = 'Did not ask to reset your password? Ignore this email and your password will stay the same.';
        $footerNote = 'Account security notice';
        $text = <<<TEXT
LAGALAG MOUNTAIN RESORT
Password Reset

Hi {$firstName},

Enter this 6-digit code to reset your Lagalag Mountain Resort password:

{$code}

This code expires in {$minutes} minutes. Do not share it with anyone.
{$securityNote}

--
Lagalag Mountain Resort · Bongbongan II, Hamtic, Antique
TEXT;
    } else {
        $badge = 'Verify Email';
        $badgeBg = '#ecfdf5';
        $badgeBorder = '#a7f3d0';
        $badgeColor = '#065f46';
        $subject = sanitize_mail_header("{$code} — Verify your Lagalag Mountain Resort email");
        $title = "Hi {$firstName}, verify your email";
        $preheader = "Use code {$code} to verify your email address. Expires in {$minutes} minutes.";
        $intro = 'Enter this 6-digit verification code to verify your email address and finish creating your Lagalag Mountain Resort account.';
        $codeLabel = 'VERIFICATION CODE';
        $securityNote = 'Did not create a Lagalag Mountain Resort account? You can safely ignore this email.';
        $footerNote = 'Account verification notice';
        $text = <<<TEXT
LAGALAG MOUNTAIN RESORT
Verify Email

Hi {$firstName},

Enter this 6-digit verification code to verify your email address and finish creating your account:

{$code}

This code expires in {$minutes} minutes. Do not share it with anyone.
{$securityNote}

--
Lagalag Mountain Resort · Bongbongan II, Hamtic, Antique
TEXT;
    }

    $bodyHtml = <<<HTML
              <p style="margin:0 0 20px 0;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:#33483f;">
                {$intro}
              </p>
              <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;background-color:#f3f5eb;border:1px solid #d7e4dc;border-radius:12px;margin:0 0 20px 0;">
                <tr>
                  <td style="padding:18px 20px;text-align:center;">
                    <div style="font-family:Arial,Helvetica,sans-serif;font-size:11px;font-weight:700;letter-spacing:0.16em;text-transform:uppercase;color:#065f46;margin-bottom:10px;">
                      {$codeLabel}
                    </div>
                    <div style="background-color:#ffffff;border:1px dashed #059669;border-radius:10px;padding:16px 12px;font-family:'Courier New',Courier,monospace;font-size:32px;font-weight:700;letter-spacing:8px;line-height:1.1;color:#064e3b;">
                      {$safeCode}
                    </div>
                    <div style="font-family:Arial,Helvetica,sans-serif;font-size:12px;color:#52655d;margin-top:10px;">
                      Expires in <strong style="color:#064e3b;">{$minutes} minutes</strong> · One-time use
                    </div>
                  </td>
                </tr>
              </table>
              <p style="margin:0;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:1.55;color:#52655d;">
                For your safety, never share this code. {$securityNote}
              </p>
HTML;

    $html = email_layout($title, $bodyHtml, [
        'badge' => $badge,
        'badge_bg' => $badgeBg,
        'badge_border' => $badgeBorder,
        'badge_color' => $badgeColor,
        'preheader' => $preheader,
        'subject' => $subject,
        'footer_note' => $footerNote,
    ]);

    return ['subject' => $subject, 'html' => $html, 'text' => $text];
}

/**
 * Pure builder for pending, confirmed and declined reservation emails.
 *
 * @return array{subject:string, html:string, text:string}
 */
function build_booking_email(array $reservation, ?string $siteUrl = null): array
{
    $id = (int) ($reservation['id'] ?? 0);
    $ref = $id > 0 ? reference_code($id) : 'LMR-0000';
    $token = trim((string) ($reservation['token'] ?? ''));

    $statusRaw = strtolower(trim((string) ($reservation['status'] ?? 'pending')));
    $status = in_array($statusRaw, ['pending', 'confirmed', 'declined'], true) ? $statusRaw : 'pending';

    $guestName = trim((string) ($reservation['guest_name'] ?? ''));
    if ($guestName === '') {
        $guestName = 'Guest';
    }
    $firstName = explode(' ', $guestName)[0] ?: 'Guest';

    $unitName = trim((string) ($reservation['unit_name'] ?? ''));
    if ($unitName === '') {
        $unitName = 'Accommodation';
    }
    $unitTypeRaw = strtolower(trim((string) ($reservation['unit_type'] ?? 'room')));
    $isCottage = $unitTypeRaw === 'cottage';
    $unitTypeLabel = $isCottage ? 'Cottage' : ($unitTypeRaw === 'room' ? 'Room' : ucfirst($unitTypeRaw));

    $startRaw = trim((string) ($reservation['start_date'] ?? ''));
    $endRaw = trim((string) ($reservation['end_date'] ?? ''));
    $startDate = parse_date($startRaw);
    $endDate = parse_date($endRaw);
    $days = ($startDate !== null && $endDate !== null && $endDate > $startDate)
        ? stay_days($startRaw, $endRaw)
        : 1;

    $startDisplay = $startDate !== null ? $startDate->format('M j, Y') : $startRaw;
    $endDisplay = $endDate !== null ? $endDate->format('M j, Y') : $endRaw;

    if ($isCottage) {
        $datesLabel = 'Date';
        $datesDisplay = $startDisplay !== '' ? "{$startDisplay} (Day use)" : 'Day use';
        $unitChargeLabel = 'Accommodation (Day use)';
    } else {
        $nightWord = $days === 1 ? 'night' : 'nights';
        $datesLabel = 'Stay dates';
        $datesDisplay = ($startDisplay !== '' && $endDisplay !== '')
            ? "{$startDisplay} – {$endDisplay} ({$days} {$nightWord})"
            : "{$days} {$nightWord}";
        $unitChargeLabel = "Accommodation ({$days} {$nightWord})";
    }

    $adults = max(0, (int) ($reservation['adults'] ?? 0));
    $kids = max(0, (int) ($reservation['kids'] ?? 0));
    $guestsDisplay = $adults . ' ' . ($adults === 1 ? 'adult' : 'adults')
        . ', ' . $kids . ' ' . ($kids === 1 ? 'kid' : 'kids');

    $unitTotal = money((float) ($reservation['unit_total'] ?? 0));
    $entranceTotal = money((float) ($reservation['entrance_total'] ?? 0));
    $total = money((float) ($reservation['total'] ?? 0));
    $adminNote = str_replace(["\r\n", "\r"], "\n", trim((string) ($reservation['admin_note'] ?? '')));

    $statusMeta = [
        'pending' => [
            'badge' => 'Pending',
            'badge_bg' => '#fffbeb',
            'badge_border' => '#fde68a',
            'badge_color' => '#92400e',
            'accent' => '#d97706',
            'subject' => "Booking Request Received ({$ref}) — Pending Review · Lagalag Mountain Resort",
            'title' => 'Booking request received',
            'preheader' => "We received booking request {$ref} for {$unitName}. It is pending review.",
            'summary' => "Thank you for submitting a booking request for {$unitName}. Your request is currently pending and awaiting review by our resort team. We will send another email once a decision is made.",
            'footer_note' => 'Booking request receipt',
        ],
        'confirmed' => [
            'badge' => 'Confirmed',
            'badge_bg' => '#ecfdf5',
            'badge_border' => '#a7f3d0',
            'badge_color' => '#065f46',
            'accent' => '#059669',
            'subject' => "Booking Confirmed ({$ref}) · Lagalag Mountain Resort",
            'title' => 'Your booking is confirmed',
            'preheader' => "Good news: booking request {$ref} for {$unitName} has been approved and confirmed.",
            'summary' => "Your booking request for {$unitName} has been approved and is now confirmed. Keep your booking reference {$ref} handy for your stay.",
            'footer_note' => 'Booking confirmation',
        ],
        'declined' => [
            'badge' => 'Declined',
            'badge_bg' => '#fef2f2',
            'badge_border' => '#fecaca',
            'badge_color' => '#991b1b',
            'accent' => '#dc2626',
            'subject' => "Booking Update ({$ref}) — Not Confirmed · Lagalag Mountain Resort",
            'title' => 'Booking request not confirmed',
            'preheader' => "Update on booking request {$ref}: your request was declined and was not confirmed.",
            'summary' => "Your booking request for {$unitName} was declined and was not confirmed. If your dates are flexible, you are welcome to submit a new request for other available dates.",
            'footer_note' => 'Booking status update',
        ],
    ][$status];

    $subject = sanitize_mail_header($statusMeta['subject']);
    $trustedBaseUrl = trusted_site_url($siteUrl);
    $hasValidToken = preg_match('/^[a-f0-9]{32}$/', $token) === 1;
    $statusUrl = null;
    $ctaLabel = '';
    if ($trustedBaseUrl !== null) {
        if ($hasValidToken) {
            $statusUrl = $trustedBaseUrl . '/html/status.php?token=' . rawurlencode($token);
            $ctaLabel = 'View booking status';
        } else {
            $statusUrl = $trustedBaseUrl . '/html/my-bookings.php';
            $ctaLabel = 'Open My bookings';
        }
    }

    $safeFirst = h($firstName);
    $safeSummary = h($statusMeta['summary']);
    $safeRef = h($ref);
    $safeBadge = h($statusMeta['badge']);
    $safeGuestName = h($guestName);
    $safeUnitName = h($unitName);
    $safeUnitType = h($unitTypeLabel);
    $safeDatesLabel = h($datesLabel);
    $safeDatesDisplay = h($datesDisplay);
    $safeGuestsDisplay = h($guestsDisplay);
    $safeUnitChargeLabel = h($unitChargeLabel);
    $safeUnitTotal = h($unitTotal);
    $safeEntranceTotal = h($entranceTotal);
    $safeTotal = h($total);

    $adminNoteHtml = '';
    $adminNoteText = '';
    if ($adminNote !== '') {
        $safeAdminNoteHtml = nl2br(h($adminNote), false);
        $accentColor = $statusMeta['accent'];
        $adminNoteHtml = <<<HTML
              <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;margin:0 0 20px 0;background-color:#faf8f2;border:1px solid #e4ece7;border-left:4px solid {$accentColor};border-radius:8px;">
                <tr>
                  <td style="padding:14px 16px;">
                    <div style="font-family:Arial,Helvetica,sans-serif;font-size:11px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#52655d;margin-bottom:6px;">Message from the resort</div>
                    <div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.55;color:#10291f;">{$safeAdminNoteHtml}</div>
                  </td>
                </tr>
              </table>
HTML;
        $adminNoteText = "\nMessage from the resort:\n{$adminNote}\n";
    }

    $detailRows = [
        ['Guest', $safeGuestName],
        ['Accommodation', "{$safeUnitName} ({$safeUnitType})"],
        [$safeDatesLabel, $safeDatesDisplay],
        ['Guests', $safeGuestsDisplay],
    ];
    $detailRowsHtml = '';
    $lastDetailIndex = count($detailRows) - 1;
    foreach ($detailRows as $index => [$label, $value]) {
        $borderStyle = $index < $lastDetailIndex ? 'border-bottom:1px solid #edf2ee;' : '';
        $detailRowsHtml .= <<<HTML
                <tr>
                  <td style="padding:10px 0;{$borderStyle}font-family:Arial,Helvetica,sans-serif;font-size:13px;color:#52655d;vertical-align:top;width:36%;">{$label}</td>
                  <td align="right" style="padding:10px 0 10px 12px;{$borderStyle}font-family:Arial,Helvetica,sans-serif;font-size:13px;font-weight:700;color:#10291f;text-align:right;vertical-align:top;">{$value}</td>
                </tr>
HTML;
    }

    if ($statusUrl !== null) {
        $safeStatusUrl = h($statusUrl);
        $safeCtaLabel = h($ctaLabel);
        $ctaHtml = <<<HTML
              <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;margin-top:22px;">
                <tr>
                  <td align="center" style="padding:0;">
                    <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                      <tr>
                        <td align="center" style="background-color:#065f46;border-radius:10px;">
                          <a href="{$safeStatusUrl}" style="display:inline-block;padding:13px 24px;font-family:Arial,Helvetica,sans-serif;font-size:13px;font-weight:700;letter-spacing:0.06em;text-transform:uppercase;color:#ffffff;text-decoration:none;">{$safeCtaLabel}</a>
                        </td>
                      </tr>
                    </table>
                  </td>
                </tr>
                <tr>
                  <td align="center" style="padding-top:10px;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.5;color:#52655d;word-break:break-all;">
                    Or open this link: {$safeStatusUrl}
                  </td>
                </tr>
              </table>
HTML;
        $ctaText = "Check booking status: {$statusUrl}";
    } else {
        $ctaHtml = <<<HTML
              <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;margin-top:22px;background-color:#f3f5eb;border:1px solid #d7e4dc;border-radius:12px;">
                <tr>
                  <td style="padding:15px 18px;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:1.55;color:#33483f;">
                    To check your latest booking details anytime, sign in to your account and open <strong style="color:#064e3b;">My bookings</strong> on the Lagalag Mountain Resort website with reference <strong style="color:#064e3b;">{$safeRef}</strong>.
                  </td>
                </tr>
              </table>
HTML;
        $ctaText = "To check your latest booking details anytime, sign in to your account and open My bookings on the Lagalag Mountain Resort website using reference {$ref}.";
    }

    $bodyHtml = <<<HTML
              <p style="margin:0 0 8px 0;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;font-weight:700;color:#10291f;">
                Hi {$safeFirst},
              </p>
              <p style="margin:0 0 20px 0;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:#33483f;">
                {$safeSummary}
              </p>
              <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;background-color:#faf8f2;border:1px solid #d7e4dc;border-radius:12px;margin:0 0 20px 0;">
                <tr>
                  <td style="padding:14px 18px;">
                    <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;">
                      <tr>
                        <td align="left" valign="middle">
                          <div style="font-family:Arial,Helvetica,sans-serif;font-size:10px;font-weight:700;letter-spacing:0.14em;text-transform:uppercase;color:#52655d;">Booking Reference</div>
                          <div style="font-family:Arial,Helvetica,sans-serif;font-size:20px;font-weight:700;letter-spacing:0.04em;color:#064e3b;margin-top:3px;">{$safeRef}</div>
                        </td>
                        <td align="right" valign="middle">
                          <div style="font-family:Arial,Helvetica,sans-serif;font-size:10px;font-weight:700;letter-spacing:0.14em;text-transform:uppercase;color:#52655d;">Status</div>
                          <div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;font-weight:700;color:{$statusMeta['badge_color']};margin-top:3px;">{$safeBadge}</div>
                        </td>
                      </tr>
                    </table>
                  </td>
                </tr>
              </table>
              {$adminNoteHtml}
              <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;margin:0 0 20px 0;">
                <tr>
                  <td colspan="2" style="padding:0 0 8px 0;font-family:Arial,Helvetica,sans-serif;font-size:11px;font-weight:700;letter-spacing:0.14em;text-transform:uppercase;color:#065f46;border-bottom:1px solid #d7e4dc;">
                    Reservation Summary
                  </td>
                </tr>
                {$detailRowsHtml}
              </table>
              <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;background-color:#faf8f2;border:1px solid #d7e4dc;border-radius:12px;">
                <tr>
                  <td style="padding:16px 18px;">
                    <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;">
                      <tr>
                        <td colspan="2" style="padding:0 0 10px 0;font-family:Arial,Helvetica,sans-serif;font-size:11px;font-weight:700;letter-spacing:0.14em;text-transform:uppercase;color:#065f46;">
                          Price Breakdown
                        </td>
                      </tr>
                      <tr>
                        <td style="padding:6px 0;font-family:Arial,Helvetica,sans-serif;font-size:13px;color:#52655d;">{$safeUnitChargeLabel}</td>
                        <td align="right" style="padding:6px 0 6px 12px;font-family:Arial,Helvetica,sans-serif;font-size:13px;font-weight:600;color:#10291f;white-space:nowrap;">{$safeUnitTotal}</td>
                      </tr>
                      <tr>
                        <td style="padding:6px 0 12px 0;font-family:Arial,Helvetica,sans-serif;font-size:13px;color:#52655d;">Entrance fees ({$safeGuestsDisplay})</td>
                        <td align="right" style="padding:6px 0 12px 12px;font-family:Arial,Helvetica,sans-serif;font-size:13px;font-weight:600;color:#10291f;white-space:nowrap;">{$safeEntranceTotal}</td>
                      </tr>
                      <tr>
                        <td style="padding:12px 0 0 0;border-top:2px solid #cce0d5;font-family:Arial,Helvetica,sans-serif;font-size:14px;font-weight:700;color:#064e3b;">Total</td>
                        <td align="right" style="padding:12px 0 0 12px;border-top:2px solid #cce0d5;font-family:Arial,Helvetica,sans-serif;font-size:19px;font-weight:700;color:#064e3b;white-space:nowrap;">{$safeTotal}</td>
                      </tr>
                    </table>
                  </td>
                </tr>
              </table>
              {$ctaHtml}
HTML;

    $html = email_layout($statusMeta['title'], $bodyHtml, [
        'badge' => $statusMeta['badge'],
        'badge_bg' => $statusMeta['badge_bg'],
        'badge_border' => $statusMeta['badge_border'],
        'badge_color' => $statusMeta['badge_color'],
        'preheader' => $statusMeta['preheader'],
        'subject' => $subject,
        'footer_note' => $statusMeta['footer_note'],
    ]);

    $text = <<<TEXT
LAGALAG MOUNTAIN RESORT
Status: {$statusMeta['badge']}
Reference: {$ref}

Hi {$firstName},

{$statusMeta['summary']}
{$adminNoteText}
Reservation Summary:
- Guest: {$guestName}
- Accommodation: {$unitName} ({$unitTypeLabel})
- {$datesLabel}: {$datesDisplay}
- Guests: {$guestsDisplay}

Price Breakdown:
- {$unitChargeLabel}: {$unitTotal}
- Entrance fees ({$guestsDisplay}): {$entranceTotal}
- Total: {$total}

{$ctaText}

--
Lagalag Mountain Resort · Bongbongan II, Hamtic, Antique
TEXT;

    return ['subject' => $subject, 'html' => $html, 'text' => $text];
}

/**
 * Pure builder for admin email replies to guest contact messages.
 *
 * @return array{subject:string, html:string, text:string}
 */
function build_message_reply_email(array $message, string $subject, string $body): array
{
    $cleanSubject = sanitize_mail_header((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $subject));
    $replyBody = str_replace(["\r\n", "\r"], "\n", trim($body));

    $guestName = trim((string) ($message['name'] ?? ''));
    if ($guestName === '') {
        $guestName = 'Guest';
    }
    $originalMessage = str_replace(["\r\n", "\r"], "\n", trim((string) ($message['message'] ?? '')));
    $createdRaw = trim((string) ($message['created_at'] ?? ''));
    $createdTs = $createdRaw !== '' ? strtotime($createdRaw) : false;
    $createdDisplay = $createdTs !== false ? date('M j, Y · g:i A', $createdTs) : '';

    $metaText = 'From ' . $guestName . ($createdDisplay !== '' ? ' · ' . $createdDisplay : '');
    $safeGuestName = h($guestName);
    $safeReplyHtml = $replyBody !== ''
        ? nl2br(h($replyBody), false)
        : '<span style="color:#52655d;">(No message text)</span>';
    $safeMetaText = h($metaText);
    $safeOriginalHtml = $originalMessage !== ''
        ? nl2br(h($originalMessage), false)
        : '<span style="color:#52655d;">(No message text)</span>';

    $bodyHtml = <<<HTML
              <p style="margin:0 0 14px 0;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;font-weight:700;color:#10291f;">
                Hi {$safeGuestName},
              </p>
              <div style="margin:0 0 22px 0;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.65;color:#1f352c;">
                {$safeReplyHtml}
              </div>
              <p style="margin:0 0 24px 0;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6;color:#33483f;">
                Warm regards,<br>
                <strong style="color:#064e3b;">Lagalag Mountain Resort Team</strong>
              </p>
              <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;background-color:#faf8f2;border:1px solid #d7e4dc;border-left:4px solid #059669;border-radius:10px;">
                <tr>
                  <td style="padding:14px 16px;">
                    <div style="font-family:Arial,Helvetica,sans-serif;font-size:11px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#065f46;margin-bottom:4px;">
                      Your original message
                    </div>
                    <div style="font-family:Arial,Helvetica,sans-serif;font-size:12px;color:#52655d;margin-bottom:10px;">
                      {$safeMetaText}
                    </div>
                    <div style="font-family:Arial,Helvetica,sans-serif;font-size:13.5px;line-height:1.6;color:#33483f;">
                      {$safeOriginalHtml}
                    </div>
                  </td>
                </tr>
              </table>
HTML;

    $headingTitle = $cleanSubject !== '' ? $cleanSubject : 'Reply to your inquiry';
    $preheaderPreview = trim((string) preg_replace('/\s+/', ' ', $replyBody));
    $preheader = $preheaderPreview !== ''
        ? mb_strimwidth($preheaderPreview, 0, 110, '…', 'UTF-8')
        : 'Reply from Lagalag Mountain Resort';

    $html = email_layout($headingTitle, $bodyHtml, [
        'badge' => 'Inquiry Reply',
        'badge_bg' => '#ecfdf5',
        'badge_border' => '#a7f3d0',
        'badge_color' => '#065f46',
        'preheader' => $preheader,
        'subject' => $headingTitle,
        'footer_note' => 'Reply to your contact inquiry',
    ]);

    $text = <<<TEXT
LAGALAG MOUNTAIN RESORT
Subject: {$headingTitle}

Hi {$guestName},

{$replyBody}

Warm regards,
Lagalag Mountain Resort Team

---
Your original message ({$metaText}):
{$originalMessage}

--
Lagalag Mountain Resort · Bongbongan II, Hamtic, Antique
TEXT;

    return ['subject' => $cleanSubject, 'html' => $html, 'text' => $text];
}
