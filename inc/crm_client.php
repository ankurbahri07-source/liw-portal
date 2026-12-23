<?php
/** loaninwallet.in side: signed, encrypted calls to the CRM's read-only API. PHP 8. */
class CrmClient
{
    public function __construct(private string $url, private string $signKey, private string $dataKey)
    {
        if (!preg_match('~^https://~', $url) && !preg_match('~^http://127\.0\.0\.1[:/]~', $url)) throw new RuntimeException('CRM address must be https');
        foreach ([$signKey, $dataKey] as $k) if (!preg_match('/^[0-9a-f]{64}$/D', $k)) throw new RuntimeException('CRM key is not set correctly');
    }

    public function call(array $req, array $extraHeaders = []): array
    {
        $body = json_encode($req, JSON_THROW_ON_ERROR);
        $ts = (string)time();
        $nonce = bin2hex(random_bytes(16));
        $sig = hash_hmac('sha256', "liw1\n$ts\n$nonce\n" . hash('sha256', $body), hex2bin($this->signKey));
        $ch = curl_init($this->url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 45, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json', "X-Liw-Ts: $ts", "X-Liw-Nonce: $nonce", "X-Liw-Sig: $sig"], $extraHeaders)]);
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($raw === false) throw new RuntimeException('CRM not reachable: ' . curl_error($ch));
        $to = (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        if ($code >= 300 && $code < 400) throw new RuntimeException("CRM server redirected the request (HTTP $code) to " . ($to !== '' ? strtok($to, '?') : 'an unnamed address'));
        $j = json_decode($raw, true);
        if (!is_array($j) || !isset($j['iv'], $j['tag'], $j['data'])) throw new RuntimeException("CRM refused the request (HTTP $code)");
        $tag = base64_decode($j['tag'], true);
        if ($tag === false || strlen($tag) !== 16) throw new RuntimeException('CRM reply failed its check');
        $z = openssl_decrypt((string)base64_decode($j['data'], true), 'aes-256-gcm', hex2bin($this->dataKey), OPENSSL_RAW_DATA, (string)base64_decode($j['iv'], true), $tag, "liw1|$nonce");
        $plain = $z === false ? false : @gzuncompress($z, 64 * 1024 * 1024);
        if ($plain === false) throw new RuntimeException('CRM reply failed its check');
        $d = json_decode($plain, true, 512, JSON_THROW_ON_ERROR);
        if (empty($d['ok'])) throw new RuntimeException('CRM error: ' . ($d['error'] ?? 'unknown'));
        return $d;
    }
}
