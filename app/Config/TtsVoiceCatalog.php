<?php

namespace App\Config;

final class TtsVoiceCatalog
{
    public const PROVIDERS = ['browser', 'edge', 'gemini', 'openai'];

    public const DEFAULT_VOICE = [
        'edge' => 'id-ID-GadisNeural',
        'gemini' => 'Sulafat',
        'openai' => 'coral',
    ];

    public const DEFAULT_STYLE = 'santai';

    /**
     * Daftar 4 gaya/mood bicara yang dikirim sebagai Voice Direction ke Gemini & OpenAI TTS.
     *
     * @return array<string, array{id: string, label: string, description: string, instruction: string}>
     */
    public static function styles(): array
    {
        return [
            'santai' => [
                'id' => 'santai',
                'label' => 'Santai & Ramah',
                'description' => 'Hangat, akrab, jeda napas alami seperti rekan kerja',
                'instruction' => 'Bicara dalam Bahasa Indonesia yang santai, hangat, akrab, dan natural seperti teman kerja sedang mengobrol.',
            ],
            'profesional' => [
                'id' => 'profesional',
                'label' => 'Profesional & Tenang',
                'description' => 'Jelas, berwibawa, seperti konsultan keuangan senior',
                'instruction' => 'Bicara dalam Bahasa Indonesia yang tenang, jelas, berwibawa, namun tetap ramah seperti konsultan keuangan sekolah.',
            ],
            'ceria' => [
                'id' => 'ceria',
                'label' => 'Ceria & Bersemangat',
                'description' => 'Antusias, positif, intonasi segar dan hidup',
                'instruction' => 'Bicara dalam Bahasa Indonesia dengan nada ceria, antusias, hangat, dan intonasi hidup.',
            ],
            'tegas' => [
                'id' => 'tegas',
                'label' => 'Tegas & Ringkas',
                'description' => 'Mantap, lugas, fokus pada inti & angka',
                'instruction' => 'Bicara dalam Bahasa Indonesia dengan nada mantap, lugas, tegas, dan jelas pada penekanan angka penting.',
            ],
        ];
    }

    /**
     * 30 karakter suara resmi Google Gemini 2.5 Flash TTS.
     *
     * @return list<array{id: string, name: string, gender: string, tone: string, description: string}>
     */
    public static function geminiVoices(): array
    {
        return [
            ['id' => 'Sulafat', 'name' => 'Sulafat', 'gender' => 'female', 'tone' => 'Hangat', 'description' => 'Hangat, ramah, cocok untuk ngobrol santai sehari-hari'],
            ['id' => 'Aoede', 'name' => 'Aoede', 'gender' => 'female', 'tone' => 'Santai', 'description' => 'Ringan, luwes, mengalir santai tanpa kesan kaku'],
            ['id' => 'Kore', 'name' => 'Kore', 'gender' => 'female', 'tone' => 'Tegas', 'description' => 'Jelas, mantap, cocok untuk laporan dan arahan'],
            ['id' => 'Leda', 'name' => 'Leda', 'gender' => 'female', 'tone' => 'Muda', 'description' => 'Segar, awet muda, ramah dan komunikatif'],
            ['id' => 'Zephyr', 'name' => 'Zephyr', 'gender' => 'female', 'tone' => 'Cerah', 'description' => 'Cerah, ekspresif, penuh semangat positif'],
            ['id' => 'Callirrhoe', 'name' => 'Callirrhoe', 'gender' => 'female', 'tone' => 'Luwes', 'description' => 'Tenang, santai, nyaman didengarkan lama'],
            ['id' => 'Autonoe', 'name' => 'Autonoe', 'gender' => 'female', 'tone' => 'Cerah', 'description' => 'Terang, artikulasi rapi dan bersahabat'],
            ['id' => 'Despina', 'name' => 'Despina', 'gender' => 'female', 'tone' => 'Halus', 'description' => 'Lembut, mulus, sopan dan menenangkan'],
            ['id' => 'Erinome', 'name' => 'Erinome', 'gender' => 'female', 'tone' => 'Jernih', 'description' => 'Jernih, terstruktur, sangat mudah dipahami'],
            ['id' => 'Laomedeia', 'name' => 'Laomedeia', 'gender' => 'female', 'tone' => 'Ceria', 'description' => 'Ceria, lincah, cocok untuk suasana energik'],
            ['id' => 'Achernar', 'name' => 'Achernar', 'gender' => 'female', 'tone' => 'Lembut', 'description' => 'Halus, ramah, teduh dan empatik'],
            ['id' => 'Gacrux', 'name' => 'Gacrux', 'gender' => 'female', 'tone' => 'Dewasa', 'description' => 'Matang, berwibawa, seperti mentor senior'],
            ['id' => 'Vindemiatrix', 'name' => 'Vindemiatrix', 'gender' => 'female', 'tone' => 'Teduh', 'description' => 'Tenang, lembut, meyakinkan dan sabar'],
            ['id' => 'Achird', 'name' => 'Achird', 'gender' => 'male', 'tone' => 'Akrab', 'description' => 'Bersahabat, hangat seperti rekan kerja dekat'],
            ['id' => 'Puck', 'name' => 'Puck', 'gender' => 'male', 'tone' => 'Ceria', 'description' => 'Antusias, ekspresif, asyik diajak berdiskusi'],
            ['id' => 'Charon', 'name' => 'Charon', 'gender' => 'male', 'tone' => 'Informatif', 'description' => 'Tenang, dalam, cocok untuk menjelaskan data'],
            ['id' => 'Fenrir', 'name' => 'Fenrir', 'gender' => 'male', 'tone' => 'Energik', 'description' => 'Bersemangat, dinamis, penuh antusiasme'],
            ['id' => 'Orus', 'name' => 'Orus', 'gender' => 'male', 'tone' => 'Tegas', 'description' => 'Mantap, fokus, langsung ke inti pembahasan'],
            ['id' => 'Enceladus', 'name' => 'Enceladus', 'gender' => 'male', 'tone' => 'Tenang', 'description' => 'Rendah, rileks, santai dan tidak terburu-buru'],
            ['id' => 'Iapetus', 'name' => 'Iapetus', 'gender' => 'male', 'tone' => 'Jernih', 'description' => 'Jelas, profesional, artikulasi sangat bersih'],
            ['id' => 'Umbriel', 'name' => 'Umbriel', 'gender' => 'male', 'tone' => 'Santai', 'description' => 'Kasual, luwes, enak diajak obrolan ringan'],
            ['id' => 'Algieba', 'name' => 'Algieba', 'gender' => 'male', 'tone' => 'Halus', 'description' => 'Mulus, hangat, berkarisma seperti penyiar'],
            ['id' => 'Algenib', 'name' => 'Algenib', 'gender' => 'male', 'tone' => 'Beratnya Khas', 'description' => 'Berat, berwibawa, berkarakter kuat'],
            ['id' => 'Rasalgethi', 'name' => 'Rasalgethi', 'gender' => 'male', 'tone' => 'Informatif', 'description' => 'Analitis, tertata, cocok untuk audit & evaluasi'],
            ['id' => 'Alnilam', 'name' => 'Alnilam', 'gender' => 'male', 'tone' => 'Mantap', 'description' => 'Tegas, solid, meyakinkan untuk keputusan'],
            ['id' => 'Schedar', 'name' => 'Schedar', 'gender' => 'male', 'tone' => 'Seimbang', 'description' => 'Stabil, netral, konsisten dan nyaman'],
            ['id' => 'Pulcherrima', 'name' => 'Pulcherrima', 'gender' => 'male', 'tone' => 'Lugas', 'description' => 'Terbuka, langsung ke pokok masalah'],
            ['id' => 'Zubenelgenubi', 'name' => 'Zubenelgenubi', 'gender' => 'male', 'tone' => 'Kasual', 'description' => 'Santai, luwes seperti teman ngobrol'],
            ['id' => 'Sadachbia', 'name' => 'Sadachbia', 'gender' => 'male', 'tone' => 'Hidup', 'description' => 'Ekspresif, komunikatif dan penuh semangat'],
            ['id' => 'Sadaltager', 'name' => 'Sadaltager', 'gender' => 'male', 'tone' => 'Bijak', 'description' => 'Berwawasan, tenang seperti konsultan ahli'],
        ];
    }

    /**
     * 11 karakter suara resmi OpenAI gpt-4o-mini-tts.
     *
     * @return list<array{id: string, name: string, gender: string, tone: string, description: string}>
     */
    public static function openaiVoices(): array
    {
        return [
            ['id' => 'coral', 'name' => 'Coral', 'gender' => 'female', 'tone' => 'Hangat', 'description' => 'Hangat, ekspresif, sangat natural untuk obrolan'],
            ['id' => 'nova', 'name' => 'Nova', 'gender' => 'female', 'tone' => 'Cerah', 'description' => 'Lincah, jernih, modern dan bersahabat'],
            ['id' => 'shimmer', 'name' => 'Shimmer', 'gender' => 'female', 'tone' => 'Lembut', 'description' => 'Halus, ramah, tenang dan sopan'],
            ['id' => 'sage', 'name' => 'Sage', 'gender' => 'female', 'tone' => 'Tenang', 'description' => 'Dewasa, bijak, cocok untuk penjelasan detail'],
            ['id' => 'alloy', 'name' => 'Alloy', 'gender' => 'female', 'tone' => 'Seimbang', 'description' => 'Netral, rapi, serbaguna untuk segala topik'],
            ['id' => 'ash', 'name' => 'Ash', 'gender' => 'male', 'tone' => 'Santai', 'description' => 'Akrab, jelas, seperti rekan diskusi yang luwes'],
            ['id' => 'ballad', 'name' => 'Ballad', 'gender' => 'male', 'tone' => 'Ekspresif', 'description' => 'Hangat, bercerita dengan intonasi hidup'],
            ['id' => 'echo', 'name' => 'Echo', 'gender' => 'male', 'tone' => 'Halus', 'description' => 'Tenang, bersih, nyaman untuk penjelasan panjang'],
            ['id' => 'fable', 'name' => 'Fable', 'gender' => 'male', 'tone' => 'Dinamis', 'description' => 'Komunikatif, bertenaga, menarik perhatian'],
            ['id' => 'onyx', 'name' => 'Onyx', 'gender' => 'male', 'tone' => 'Berwibawa', 'description' => 'Dalam, tegas, mantap untuk ringkasan eksekutif'],
            ['id' => 'verse', 'name' => 'Verse', 'gender' => 'male', 'tone' => 'Ceria', 'description' => 'Segar, fleksibel, santai dan bersahabat'],
        ];
    }

    /**
     * 12 karakter Microsoft Edge Neural TTS yang fasih Bahasa Indonesia
     * (2 suara asli id-ID + 10 suara Multilingual Neural, gratis tanpa API Key).
     *
     * @return list<array{id: string, name: string, gender: string, tone: string, description: string}>
     */
    public static function edgeVoices(): array
    {
        return [
            ['id' => 'id-ID-GadisNeural', 'name' => 'Gadis (ID)', 'gender' => 'female', 'tone' => 'Hangat', 'description' => 'Suara asli Indonesia yang hangat, ramah, dan paling natural'],
            ['id' => 'id-ID-ArdiNeural', 'name' => 'Ardi (ID)', 'gender' => 'male', 'tone' => 'Tenang', 'description' => 'Suara asli Indonesia pria yang tenang, jelas, dan profesional'],
            ['id' => 'en-US-AvaMultilingualNeural', 'name' => 'Ava', 'gender' => 'female', 'tone' => 'Ekspresif', 'description' => 'Multilingual hangat, ekspresif, sangat nyaman diajak ngobrol'],
            ['id' => 'en-US-EmmaMultilingualNeural', 'name' => 'Emma', 'gender' => 'female', 'tone' => 'Ceria', 'description' => 'Multilingual ramah, ceria, intonasi hidup dan bersahabat'],
            ['id' => 'de-DE-SeraphinaMultilingualNeural', 'name' => 'Seraphina', 'gender' => 'female', 'tone' => 'Profesional', 'description' => 'Multilingual halus, rapi, cocok untuk paparan keuangan'],
            ['id' => 'fr-FR-VivienneMultilingualNeural', 'name' => 'Vivienne', 'gender' => 'female', 'tone' => 'Elegan', 'description' => 'Multilingual jernih, lembut, dan berkarisma'],
            ['id' => 'zh-CN-XiaoxiaoMultilingualNeural', 'name' => 'Xiaoxiao', 'gender' => 'female', 'tone' => 'Muda', 'description' => 'Multilingual segar, lembut, dan komunikatif'],
            ['id' => 'en-US-AndrewMultilingualNeural', 'name' => 'Andrew', 'gender' => 'male', 'tone' => 'Akrab', 'description' => 'Multilingual luwes, santai seperti rekan kerja dekat'],
            ['id' => 'en-US-BrianMultilingualNeural', 'name' => 'Brian', 'gender' => 'male', 'tone' => 'Informatif', 'description' => 'Multilingual mantap, jelas, enak untuk menjelaskan data'],
            ['id' => 'de-DE-FlorianMultilingualNeural', 'name' => 'Florian', 'gender' => 'male', 'tone' => 'Berwibawa', 'description' => 'Multilingual tenang, matang, dan meyakinkan'],
            ['id' => 'fr-FR-RemyMultilingualNeural', 'name' => 'Remy', 'gender' => 'male', 'tone' => 'Ceria', 'description' => 'Multilingual komunikatif, ramah, dan penuh semangat'],
            ['id' => 'it-IT-GiuseppeMultilingualNeural', 'name' => 'Giuseppe', 'gender' => 'male', 'tone' => 'Santai', 'description' => 'Multilingual kasual, hangat, dan bersahabat'],
        ];
    }

    /**
     * @return list<array{id: string, name: string, gender: string, tone: string, description: string}>
     */
    public static function voicesForProvider(string $provider): array
    {
        return match ($provider) {
            'edge' => self::edgeVoices(),
            'gemini' => self::geminiVoices(),
            'openai' => self::openaiVoices(),
            default => [],
        };
    }

    /**
     * Parameter prosody SSML (rate delta % & pitch Hz) untuk gaya bicara Edge Neural TTS.
     *
     * @return array{rate_delta: int, pitch: string}
     */
    public static function edgeStyleProsody(string $styleId): array
    {
        return match (self::resolveStyle($styleId)) {
            'profesional' => ['rate_delta' => -4, 'pitch' => '-2Hz'],
            'ceria' => ['rate_delta' => 6, 'pitch' => '+3Hz'],
            'tegas' => ['rate_delta' => 4, 'pitch' => '-3Hz'],
            default => ['rate_delta' => 0, 'pitch' => '+0Hz'],
        };
    }

    public static function isValidVoice(string $provider, string $voiceId): bool
    {
        foreach (self::voicesForProvider($provider) as $voice) {
            if ($voice['id'] === $voiceId) {
                return true;
            }
        }

        return false;
    }

    public static function resolveVoice(string $provider, ?string $voiceId): string
    {
        if (is_string($voiceId) && self::isValidVoice($provider, $voiceId)) {
            return $voiceId;
        }

        return self::DEFAULT_VOICE[$provider] ?? '';
    }

    public static function resolveStyle(?string $styleId): string
    {
        $styles = self::styles();
        if (is_string($styleId) && isset($styles[$styleId])) {
            return $styleId;
        }

        return self::DEFAULT_STYLE;
    }

    public static function styleInstruction(string $styleId): string
    {
        $styles = self::styles();
        $resolved = self::resolveStyle($styleId);

        return $styles[$resolved]['instruction'];
    }
}
