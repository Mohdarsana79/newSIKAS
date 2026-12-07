<?php

namespace App\Services\Ai;

use RuntimeException;

/**
 * Klien 100% PHP murni untuk Microsoft Edge Neural TTS (Read Aloud WebSocket + Sec-MS-GEC V2).
 * Tidak bergantung pada child process Node.js/Python sehingga bebas dari crash CSPRNG Apache/Windows
 * dan bebas overhead cold-start proses eksternal.
 */
class EdgeTtsClient
{
    private const TRUSTED_CLIENT_TOKEN = '6A5AA1D4EAFF4E9FB37E23D68491D6F4';

    private const HOST = 'speech.platform.bing.com';

    private const PATH = '/consumer/speech/synthesize/readaloud/edge/v1';

    private const SEC_MS_GEC_VERSION = '2-143.0.3650.96';

    private const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Safari/537.36 Edg/143.0.0.0';

    private const ORIGIN = 'chrome-extension://jdiccldimpdaibmpdkjnbmckianbfold';

    private const OUTPUT_FORMAT = 'audio-24khz-48kbitrate-mono-mp3';

    private const EDGE_COPYRIGHT = 'Copyright (C) Microsoft Corporation. All rights reserved.';

    private static int $clockOffsetSeconds = 0;

    /**
     * Mensintesis teks menjadi binary MP3 24kHz menggunakan Microsoft Edge Neural TTS.
     *
     * @throws RuntimeException
     */
    public function synthesize(
        string $text,
        string $voice = 'id-ID-GadisNeural',
        string $rate = '+0%',
        string $pitch = '+0Hz',
        int $timeoutSeconds = 20,
    ): string {
        $text = trim($text);
        if ($text === '') {
            throw new RuntimeException('Teks tidak boleh kosong.');
        }

        try {
            return $this->performSynthesis($text, $voice, $rate, $pitch, $timeoutSeconds, true);
        } catch (RuntimeException $e) {
            throw $e;
        }
    }

    /**
     * Menghitung token autentikasi Sec-MS-GEC V2 (<CS64>-<SHA256>).
     */
    public static function generateSecMsGec(?int $unixTimestamp = null): string
    {
        $now = ($unixTimestamp ?? time()) + self::$clockOffsetSeconds;
        $ticks = $now + 11644473600;
        $rounded = $ticks - ($ticks % 300);
        // 10_000_000 ticks per second — susun sebagai string untuk menghindari overflow presisi
        $windowsTicks = (string) $rounded.'0000000';

        return self::hashSecMsGecV2($windowsTicks.self::TRUSTED_CLIENT_TOKEN);
    }

    /**
     * Implementasi bit-exact Sec-MS-GEC v2 (<16-hex CS64>-<64-hex SHA-256>).
     */
    public static function hashSecMsGecV2(string $ticksAndToken): string
    {
        $message = self::EDGE_COPYRIGHT.$ticksAndToken;
        $digest = hash('sha256', $message, true);
        $cs64Bytes = self::cs64($message, $digest);

        return strtoupper(bin2hex($cs64Bytes)).'-'.strtoupper(bin2hex($digest));
    }

    private static function cs64(string $message, string $digest): string
    {
        $digestWords = unpack('V2', substr($digest, 0, 8));
        $firstKey = ($digestWords[1] | 1) & 0xFFFFFFFF;
        $secondKey = ($digestWords[2] | 1) & 0xFFFFFFFF;

        $padRemainder = strlen($message) % 8;
        $padded = $padRemainder === 0 ? $message : $message.str_repeat("\x00", 8 - $padRemainder);
        $len = strlen($padded);

        $swapSum = 0;
        $lastSwap = 0;
        $mix = 0;
        $mixSum = 0;

        $mixFirst = [0xCF98B111, 0x87085B9F, 0x12CEB96D, 0x257E1D83];
        $mixSecond = [0xA27416F5, 0xD38396FF, 0x7C932B89, 0xBFA49F69];

        for ($offset = 0; $offset < $len; $offset += 8) {
            $pair = unpack('V2', substr($padded, $offset, 8));
            $firstWord = $pair[1] & 0xFFFFFFFF;
            $secondWord = $pair[2] & 0xFFFFFFFF;

            $firstSwap = self::swapTerm($firstWord, $firstKey, 0xEF0569FB, 0x76F50F34, 0xC3EFEA97);
            $lastSwap = self::swapTerm($secondWord, $secondKey, 0xC31713DB, 0x1881CE3C, 0x35BD1EC9);
            $swapSum = ($swapSum + $firstSwap + $lastSwap) & 0xFFFFFFFF;

            $mix = self::swapAndMultiply(
                self::imul32(($mix + $firstWord) & 0xFFFFFFFF, $firstKey),
                $mixFirst,
            );
            $mixSum = ($mixSum + $mix) & 0xFFFFFFFF;

            $mix = self::swapAndMultiply(
                self::imul32(($mix + $secondWord) & 0xFFFFFFFF, $secondKey),
                $mixSecond,
            );
            $mixSum = ($mixSum + $mix) & 0xFFFFFFFF;
        }

        return pack('VV', ($lastSwap ^ $mix) & 0xFFFFFFFF, ($swapSum ^ $mixSum) & 0xFFFFFFFF);
    }

    private static function swapTerm(
        int $word,
        int $key,
        int $swappedWordMul,
        int $swappedSumMul,
        int $swappedProductMul,
    ): int {
        $sum = (self::imul32($word, $key) + self::imul32(self::swapHalves($word), $swappedWordMul)) & 0xFFFFFFFF;
        $product = self::imul32(self::swapHalves($sum), $swappedSumMul);

        return (self::imul32(self::swapHalves($product), $swappedProductMul) + $product) & 0xFFFFFFFF;
    }

    /**
     * @param  list<int>  $multipliers
     */
    private static function swapAndMultiply(int $value, array $multipliers): int
    {
        foreach ($multipliers as $multiplier) {
            $value = self::imul32(self::swapHalves($value), $multiplier);
        }

        return $value;
    }

    private static function swapHalves(int $value): int
    {
        $value &= 0xFFFFFFFF;

        return (($value << 16) | ($value >> 16)) & 0xFFFFFFFF;
    }

    /**
     * Perkalian 32-bit unsigned bit-exact tanpa overflow float pada PHP 64-bit.
     */
    private static function imul32(int $a, int $b): int
    {
        $a &= 0xFFFFFFFF;
        $b &= 0xFFFFFFFF;
        $ah = ($a >> 16) & 0xFFFF;
        $al = $a & 0xFFFF;
        $bh = ($b >> 16) & 0xFFFF;
        $bl = $b & 0xFFFF;

        return ($al * $bl + ((($ah * $bl + $al * $bh) & 0xFFFF) << 16)) & 0xFFFFFFFF;
    }

    private function performSynthesis(
        string $text,
        string $voice,
        string $rate,
        string $pitch,
        int $timeoutSeconds,
        bool $allowClockRetry,
    ): string {
        $connectionId = bin2hex(random_bytes(16));
        $secMsGec = self::generateSecMsGec();

        $query = http_build_query([
            'TrustedClientToken' => self::TRUSTED_CLIENT_TOKEN,
            'Sec-MS-GEC' => $secMsGec,
            'Sec-MS-GEC-Version' => self::SEC_MS_GEC_VERSION,
            'ConnectionId' => $connectionId,
        ]);

        // Paksa resolusi IPv4 terlebih dahulu agar tidak menunggu timeout IPv6 di Windows
        $resolvedIp = gethostbyname(self::HOST);
        $targetHost = ($resolvedIp !== self::HOST && filter_var($resolvedIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4))
            ? $resolvedIp
            : self::HOST;

        $context = stream_context_create([
            'ssl' => [
                'peer_name' => self::HOST,
                'SNI_enabled' => true,
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);

        $errno = 0;
        $errstr = '';
        $socket = @stream_socket_client(
            "tls://{$targetHost}:443",
            $errno,
            $errstr,
            min(10, $timeoutSeconds),
            STREAM_CLIENT_CONNECT,
            $context,
        );

        if (! is_resource($socket)) {
            throw new RuntimeException("Gagal membuka koneksi TLS Edge TTS: {$errstr} ({$errno})");
        }

        stream_set_timeout($socket, $timeoutSeconds);

        try {
            $wsKey = base64_encode(random_bytes(16));
            $handshake = 'GET '.self::PATH."?{$query} HTTP/1.1\r\n"
                .'Host: '.self::HOST."\r\n"
                ."Upgrade: websocket\r\n"
                ."Connection: Upgrade\r\n"
                ."Sec-WebSocket-Key: {$wsKey}\r\n"
                ."Sec-WebSocket-Version: 13\r\n"
                .'Origin: '.self::ORIGIN."\r\n"
                .'User-Agent: '.self::USER_AGENT."\r\n"
                ."Pragma: no-cache\r\n"
                ."Cache-Control: no-cache\r\n\r\n";

            $this->writeAll($socket, $handshake);

            $headerRaw = $this->readHttpHeaders($socket);
            if (! preg_match('/^HTTP\/\d\.\d\s+(\d{3})/i', $headerRaw, $statusMatch)) {
                throw new RuntimeException('Respons handshake Edge TTS tidak valid.');
            }

            $statusCode = (int) $statusMatch[1];
            if ($statusCode === 403 && $allowClockRetry) {
                if (preg_match('/^Date:\s*(.+)$/mi', $headerRaw, $dateMatch)) {
                    $serverTs = strtotime(trim($dateMatch[1]));
                    if ($serverTs !== false) {
                        self::$clockOffsetSeconds = $serverTs - time();
                        fclose($socket);

                        return $this->performSynthesis($text, $voice, $rate, $pitch, $timeoutSeconds, false);
                    }
                }
            }

            if ($statusCode !== 101) {
                throw new RuntimeException("Handshake WebSocket Edge TTS ditolak (HTTP {$statusCode}).");
            }

            // 1. Kirim speech.config
            $configPayload = "Content-Type:application/json; charset=utf-8\r\nPath:speech.config\r\n\r\n"
                .json_encode([
                    'context' => [
                        'synthesis' => [
                            'audio' => [
                                'metadataoptions' => [
                                    'sentenceBoundaryEnabled' => 'false',
                                    'wordBoundaryEnabled' => 'false',
                                ],
                                'outputFormat' => self::OUTPUT_FORMAT,
                            ],
                        ],
                    ],
                ], JSON_UNESCAPED_SLASHES);

            $this->sendWsFrame($socket, $configPayload, 0x1);

            // 2. Kirim SSML
            $locale = preg_match('/\b([a-z]{2,}-[A-Z]{2})\b/', $voice, $m) ? $m[1] : 'id-ID';
            $escapedText = htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $requestId = bin2hex(random_bytes(16));

            $ssml = "<speak version='1.0' xmlns='http://www.w3.org/2001/10/synthesis' xml:lang='{$locale}'>"
                ."<voice name='{$voice}'>"
                ."<prosody pitch='{$pitch}' rate='{$rate}' volume='default'>{$escapedText}</prosody>"
                .'</voice></speak>';

            $ssmlPayload = "X-RequestId:{$requestId}\r\nContent-Type:application/ssml+xml\r\nPath:ssml\r\n\r\n{$ssml}";
            $this->sendWsFrame($socket, $ssmlPayload, 0x1);

            // 3. Terima frame hingga turn.end
            $audioBuffer = '';
            $deadline = microtime(true) + $timeoutSeconds;

            while (microtime(true) < $deadline) {
                $frame = $this->readWsFrame($socket);
                if ($frame === null) {
                    break;
                }

                $opcode = $frame['opcode'];
                $payload = $frame['payload'];

                if ($opcode === 0x8) {
                    // Close frame
                    break;
                }

                if ($opcode === 0x9) {
                    // Ping -> balas Pong
                    $this->sendWsFrame($socket, $payload, 0xA);

                    continue;
                }

                if ($opcode === 0x1) {
                    // Text frame
                    if (str_contains($payload, 'Path:turn.end')) {
                        break;
                    }

                    continue;
                }

                if ($opcode === 0x2 && strlen($payload) >= 2) {
                    // Binary audio frame: 2-byte big-endian header length + header + audio bytes
                    $hdrLen = unpack('n', substr($payload, 0, 2))[1];
                    $headerStr = substr($payload, 2, $hdrLen);
                    if (str_contains($headerStr, 'Path:audio')) {
                        $audioBuffer .= substr($payload, 2 + $hdrLen);
                    }
                }
            }

            if ($audioBuffer === '') {
                throw new RuntimeException('Microsoft Edge TTS tidak mengembalikan data audio.');
            }

            return $audioBuffer;
        } finally {
            if (is_resource($socket)) {
                @fclose($socket);
            }
        }
    }

    /**
     * @param  resource  $socket
     */
    private function writeAll($socket, string $data): void
    {
        $total = strlen($data);
        $written = 0;
        while ($written < $total) {
            $n = @fwrite($socket, substr($data, $written));
            if ($n === false || $n === 0) {
                throw new RuntimeException('Gagal menulis data ke socket Edge TTS.');
            }
            $written += $n;
        }
    }

    /**
     * @param  resource  $socket
     */
    private function readHttpHeaders($socket): string
    {
        $headers = '';
        while (! str_contains($headers, "\r\n\r\n")) {
            $line = @fgets($socket, 4096);
            if ($line === false) {
                break;
            }
            $headers .= $line;
            if (strlen($headers) > 16384) {
                break;
            }
        }

        return $headers;
    }

    /**
     * @param  resource  $socket
     */
    private function readExact($socket, int $length): ?string
    {
        $buffer = '';
        while (strlen($buffer) < $length) {
            $chunk = @fread($socket, $length - strlen($buffer));
            if ($chunk === false || $chunk === '') {
                $meta = stream_get_meta_data($socket);
                if ($meta['timed_out'] || $meta['eof']) {
                    return null;
                }

                return null;
            }
            $buffer .= $chunk;
        }

        return $buffer;
    }

    /**
     * Mengirim frame WebSocket RFC 6455 bermasker (client -> server).
     *
     * @param  resource  $socket
     */
    private function sendWsFrame($socket, string $payload, int $opcode): void
    {
        $len = strlen($payload);
        $header = chr(0x80 | ($opcode & 0x0F));

        if ($len <= 125) {
            $header .= chr(0x80 | $len);
        } elseif ($len <= 65535) {
            $header .= chr(0x80 | 126).pack('n', $len);
        } else {
            $header .= chr(0x80 | 127).pack('J', $len);
        }

        $mask = random_bytes(4);
        $masked = '';
        for ($i = 0; $i < $len; $i++) {
            $masked .= $payload[$i] ^ $mask[$i & 3];
        }

        $this->writeAll($socket, $header.$mask.$masked);
    }

    /**
     * Membaca satu pesan WebSocket lengkap (mendukung fragmentasi continuation frame).
     *
     * @param  resource  $socket
     * @return array{opcode: int, payload: string}|null
     */
    private function readWsFrame($socket): ?array
    {
        $messageOpcode = null;
        $fullPayload = '';

        while (true) {
            $head = $this->readExact($socket, 2);
            if ($head === null) {
                return null;
            }

            $b1 = ord($head[0]);
            $b2 = ord($head[1]);
            $fin = ($b1 & 0x80) !== 0;
            $opcode = $b1 & 0x0F;
            $masked = ($b2 & 0x80) !== 0;
            $payloadLen = $b2 & 0x7F;

            if ($payloadLen === 126) {
                $ext = $this->readExact($socket, 2);
                if ($ext === null) {
                    return null;
                }
                $payloadLen = unpack('n', $ext)[1];
            } elseif ($payloadLen === 127) {
                $ext = $this->readExact($socket, 8);
                if ($ext === null) {
                    return null;
                }
                $payloadLen = unpack('J', $ext)[1];
            }

            $maskKey = $masked ? $this->readExact($socket, 4) : '';
            if ($masked && $maskKey === null) {
                return null;
            }

            $payload = $payloadLen > 0 ? $this->readExact($socket, $payloadLen) : '';
            if ($payload === null) {
                return null;
            }

            if ($masked && $maskKey !== '') {
                $unmasked = '';
                for ($i = 0; $i < $payloadLen; $i++) {
                    $unmasked .= $payload[$i] ^ $maskKey[$i & 3];
                }
                $payload = $unmasked;
            }

            // Control frames (Close/Ping/Pong) langsung dikembalikan
            if ($opcode >= 0x8) {
                return ['opcode' => $opcode, 'payload' => $payload];
            }

            if ($messageOpcode === null) {
                $messageOpcode = $opcode;
            }
            $fullPayload .= $payload;

            if ($fin) {
                return ['opcode' => $messageOpcode, 'payload' => $fullPayload];
            }
        }
    }
}
