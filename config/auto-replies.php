<?php

declare(strict_types=1);

return [
    // Time for the team to step in before an automatic reply goes out.
    'delay_seconds' => (int) env('AUTO_REPLY_DELAY_SECONDS', 20),

    // Comments older than this are left to the team: an automatic answer days
    // later does more harm than good.
    'max_age_hours' => (int) env('AUTO_REPLY_MAX_AGE_HOURS', 48),

    // How long a private conversation stays without another automatic reply,
    // counted from the last one or from the last answer of the team.
    'conversation_pause_hours' => (int) env('AUTO_REPLY_CONVERSATION_PAUSE_HOURS', 24),

    // Safety limit for each account.
    'max_per_hour' => (int) env('AUTO_REPLY_MAX_PER_HOUR', 30),

    // Accounts that answer comments by themselves are checked more often.
    'comment_refresh' => [
        ['max_age_hours' => 72, 'interval_minutes' => 5],
        ['max_age_hours' => 720, 'interval_minutes' => 60],
    ],

    'message_interval_minutes' => (int) env('AUTO_REPLY_MESSAGE_INTERVAL', 5),

    // Words that send a comment or message to the team instead of being
    // answered. Each workspace can change its own list.
    'delicate_words' => [
        'queja', 'reclamo', 'reclamación', 'estafa', 'estafado', 'estafada', 'estafador', 'estafadores',
        'fraude', 'engaño', 'robo', 'ladrón', 'ladrones', 'mentira', 'mentiroso', 'denuncia', 'denunciar',
        'demanda', 'abogado', 'devolución', 'devolver', 'reembolso', 'pésimo', 'pésima', 'malísimo',
        'horrible', 'no funciona', 'no llegó', 'no me llegó', 'no ha llegado', 'no responden', 'no contestan',
        'roto', 'rota', 'dañado', 'dañada', 'defectuoso', 'accidente', 'alergia', 'hospital', 'emergencia',
        'complaint', 'scam', 'fraud', 'refund', 'lawyer', 'lawsuit', 'broken', 'never arrived',
    ],
];
