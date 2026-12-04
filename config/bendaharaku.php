<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | System Wallets Configuration
    |--------------------------------------------------------------------------
    */
    'system_wallets' => [
        'merchant' => env('SYSTEM_WALLET_MERCHANT', 'Merchant System'),
        'external' => env('SYSTEM_WALLET_EXTERNAL', 'External System'),
        'debt' => env('SYSTEM_WALLET_DEBT', 'System Hutang'),
        'receivable' => env('SYSTEM_WALLET_RECEIVABLE', 'System Piutang'),
    ],

    /*
    |--------------------------------------------------------------------------
    | AI Engine Configuration
    |--------------------------------------------------------------------------
    */
    'ai_context_v2_enabled' => env('AI_CONTEXT_V2', true),

    'assistant' => [
        // Pesan natural setelah transaksi tersimpan (try-catch terpisah).
        'natural_reply' => env('AI_ASSISTANT_NATURAL_REPLY', true),
        // Satu panggilan LLM klasifikasi untuk pesan ambigu; heuristik selalu jadi fallback.
        'intent_llm' => env('AI_ASSISTANT_INTENT_LLM', true),
        'max_tool_iterations' => 5,
        'loop_deadline_seconds' => 45,
        'max_history_messages' => 6,
    ],

    'ai' => [
        'feedback_weights' => [
            'transaction_type' => 0.40,
            'category_id' => 0.25,
            'wallets' => 0.20,
            'amount' => 0.10,
            'subject' => 0.05,
        ],
        'confidence' => [
            'threshold_auto_clear' => 0.85,
            'weights' => [
                // Rebalanced: ai_base + category + wallet sudah cukup untuk auto-clear
                // tanpa membutuhkan memori historis (penting untuk user baru / transaksi pertama).
                // Simulasi kasus ideal (ai=0.85, category=1, wallet=1):
                //   (0.85×0.50) + (0×0.05) + (1×0.20) + (1×0.25) = 0.425+0+0.20+0.25 = 0.875 ✓
                // Simulasi kasus Python NLP rendah (ai=0.71, category=1, wallet=1):
                //   (0.71×0.50) + (0×0.05) + (1×0.20) + (1×0.25) = 0.355+0+0.20+0.25 = 0.805 → Draft
                //   (masih draft kalau AI-nya kurang yakin — ini memang yang diinginkan)
                'ai_base' => 0.50,
                'memory_match' => 0.05, // Bonus kecil, bukan penentu utama
                'category_match' => 0.20,
                'wallet_match' => 0.25,
            ],
        ],
        'memory' => [
            'decay_rate' => 0.05,
            'prune_threshold' => 0.20,
            'max_memories' => 15,
            'max_effective_weight' => 10.0,
            // Proteksi anti-lupa: memory terbukti (sering dipakai / bobot tinggi)
            // tidak pernah dihapus prune — bobotnya dijaga minimal protect_floor.
            'protect_min_hits' => 3,
            'protect_min_weight' => 3.0,
            'protect_floor' => 1.0,
        ],
        'parser' => [
            // Python NLP dicoba lebih dulu untuk single transaction (gratis & cepat).
            // Fallback pool LLM tetap dipakai saat Python tidak yakin/gagal.
            'python_first' => env('AI_PARSER_PYTHON_FIRST', true),
            // Ambang confidence jalur primary (Python-first).
            'min_confidence' => env('AI_PARSER_MIN_CONFIDENCE', 0.85),
            // Ambang lebih rendah saat pool LLM habis — tanpa ini fallback Python praktis mati.
            'min_confidence_fallback' => env('AI_PARSER_MIN_CONFIDENCE_FALLBACK', 0.6),
        ],
        'openai_compatible' => [
            'base_url' => env('OPENAI_COMPAT_BASE_URL', 'https://api.openai.com/v1/chat/completions'),
            'api_key' => env('OPENAI_COMPAT_API_KEY', ''),
            'model' => env('OPENAI_COMPAT_MODEL', 'gpt-4o-mini'),
            'secret_header_name' => env('OPENAI_COMPAT_SECRET_HEADER_NAME', ''),
            'secret_header_value' => env('OPENAI_COMPAT_SECRET_HEADER_VALUE', ''),
        ],

        /*
         * Tarif USD per 1 juta token (prompt/completion).
         * Sumber tunggal untuk AiUsageLogger dan agregator metrik harian.
         */
        'pricing' => [
            'gemini' => [
                'input' => 0.0,
                'output' => 0.0,
                'models' => [],
            ],
            'openai' => [
                'input' => 0.0,
                'output' => 0.0,
                'models' => [
                    'gpt-4o-mini' => ['input' => 0.15, 'output' => 0.60],
                    'gpt-4o' => ['input' => 2.50, 'output' => 10.00],
                    'gpt-4.1-mini' => ['input' => 0.40, 'output' => 1.60],
                ],
            ],
            'deepseek' => [
                'input' => 0.0,
                'output' => 0.0,
                'models' => [
                    'deepseek-chat' => ['input' => 0.28, 'output' => 0.42],
                    'deepseek-reasoner' => ['input' => 0.55, 'output' => 2.19],
                ],
            ],
            'openai-compatible' => [
                'input' => 0.0,
                'output' => 0.0,
                'models' => [],
            ],
        ],

        'routing' => [
            'max_candidates_per_account' => 4,
            /*
             * Batas panggil paralel per akun AI. Worker chat yang bersamaan
             * tidak boleh menghantam akun yang sama melebihi cap ini
             * (mitigasi 429/blokir provider). ProviderConcurrencyGuard.
             */
            'max_concurrent_per_account' => 1,
        ],

        /*
         * Batas output (token) per jenis task. Nol = biarkan default
         * provider. Membungkus biaya + mengurangi JSON terpotong di tengah.
         */
        'max_output_tokens' => [
            'single' => 1024,
            'multi' => 2048,
            'assistant' => 2048,
            'agent' => 4096,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Budgeting Configuration
    |--------------------------------------------------------------------------
    */
    'budget' => [
        'expense_groups' => [
            'fixed' => 'Biaya Tetap',
            'variable' => 'Biaya Variabel',
            'sinking_fund' => 'Biaya Tidak Rutin',
            'investment' => 'Investasi & Tabungan',
            'discretionary' => 'Biaya Keinginan & Gaya Hidup',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Push Notifications
    |--------------------------------------------------------------------------
    */
    'push' => [
        'presence_ttl_seconds' => 120,
        'chat_preview_length' => 60,
        'notification_ttl_seconds' => 86400,
    ],
];
