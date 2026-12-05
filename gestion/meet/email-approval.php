<?php
declare(strict_types=1);
if (!defined('DIR_PRIVATE')) { http_response_code(404); exit; }

// Pure domain helpers. The caller must authenticate the inbound mail via a
// trusted mailbox integration, enforce sender authentication, and hold meetStore's lock.
// No network calls or commercial delivery are enabled by this module.
function meetEmailChallenge(array &$s, string $admin, int $now): string {
    if (($s['status'] ?? null) !== 'pending_approval'
        || ($s['consent']['version'] ?? null) !== ($s['version'] ?? null)
        || ($s['consent']['professional'] ?? false) !== true
        || empty($s['consent']['reference'])
        || !preg_match('/^[a-f0-9]{64}$/D', $s['pdf'] ?? '')
        || !filter_var($admin, FILTER_VALIDATE_EMAIL)) {
        throw new DomainException('Informe no disponible para revisión por correo');
    }
    $token = bin2hex(random_bytes(32));
    $s['email_review'] = [
        'token_hash' => hash('sha256', $token),
        'admin' => strtolower($admin), 'version' => $s['version'],
        'pdf' => $s['pdf'], 'expires' => $now + 604800
    ];
    return $token;
}

function meetEmailDecision(array &$s, string $token, string $authenticatedSender,
                           string $reply, int $now): string {
    $r = $s['email_review'] ?? [];
    if (($s['status'] ?? null) !== 'pending_approval'
        || ($s['consent']['version'] ?? null) !== ($s['version'] ?? null)
        || ($s['consent']['professional'] ?? false) !== true
        || empty($s['consent']['reference'])
        || ($r['version'] ?? null) !== ($s['version'] ?? null)
        || ($r['pdf'] ?? null) !== ($s['pdf'] ?? null)
        || ($r['expires'] ?? 0) <= $now
        || !preg_match('/^[a-f0-9]{64}$/D', $token)
        || !hash_equals($r['token_hash'] ?? '', hash('sha256', $token))
        || !hash_equals($r['admin'] ?? '', strtolower($authenticatedSender))) {
        throw new DomainException('Respuesta no autorizada o revisión caducada');
    }
    $reply = trim($reply);
    if (strcasecmp($reply, 'APROBADO') === 0) {
        $s['status'] = 'approved';
        $s['approved_at'] = $now;
        $s['approved_channel'] = 'email';
        unset($s['email_review']);
        return 'approved';
    }
    if (preg_match('/^CORREGIR[ \t]*[:\r\n][ \t\r\n]*(.+)$/isuD', $reply, $m)
        && strlen($m[1]) <= 8000 && trim($m[1]) !== '') {
        $s['status'] = 'correction_requested';
        $s['correction'] = ['notes' => trim($m[1]), 'at' => $now,
            'version' => $s['version'], 'pdf' => $s['pdf']];
        unset($s['email_review']);
        return 'correction_requested';
    }
    throw new DomainException('Respuesta ambigua; no se modifica el expediente');
}
