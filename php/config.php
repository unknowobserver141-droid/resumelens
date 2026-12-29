<?php
// ResumeLens AI - server configuration.
// >>> PASTE YOUR GEMINI API KEY on the 'gemini_api_key' line below (get one free at https://aistudio.google.com/apikey)
// Leave it empty and the app still works using the built-in rule-based feedback.
return [
    'db_host' => getenv('DB_HOST') ?: 'localhost',
    'db_port' => getenv('DB_PORT') ?: 3306,
    'db_name' => getenv('DB_NAME') ?: 'resumelens',
    'db_user' => getenv('DB_USER') ?: 'root',
    'db_pass' => getenv('DB_PASS') ?: '',                      // XAMPP default is an empty password

    'gemini_api_key' => getenv('GEMINI_API_KEY') ?: 'AQ.Ab8RN6KwgUBzK4mSMvroqFfOUkfIEep_P3665QPeTxRsgSDFxw',   // e.g. 'AIzaSy...'
    'gemini_model'   => 'gemini-3.5-flash-lite',               // change if Google retires this model name
    'curl_verify_ssl' => false,            // XAMPP on Windows often has no CA bundle; set true if yours does

    // Origins allowed to call the PHP API (VS Code Live Server defaults)
    'allowed_origins' => [
        'https://resumelens-6g7v.onrender.com',
        'http://localhost:5500', 'http://127.0.0.1:5500',
        'http://localhost:5501', 'http://127.0.0.1:5501',
        'http://localhost',      'http://127.0.0.1',
    ],
];
