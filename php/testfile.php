
<?php

require 'config.php';

$config = require 'config.php';

$key = $config['AQ.Ab8RN6KwgUBzK4mSMvroqFfOUkfIEep_P3665QPeTxRsgSDFxw'];
$model = $config[''];

$url = "https://generativelanguage.googleapis.com/v1beta/models/$model:generateContent";

$payload = [
    'contents' => [
        [
            'parts' => [
                ['text' => 'Say Hello.']
            ]
        ]
    ]
];

$ch = curl_init($url);

curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode($payload),
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'x-goog-api-key: ' . $key
    ],
    CURLOPT_RETURNTRANSFER => true,
]);

$response = curl_exec($ch);

$http = curl_getinfo($ch, CURLINFO_HTTP_CODE);

$error = curl_error($ch);

curl_close($ch);

echo "HTTP STATUS: " . $http . "\n";

if ($response === false) {
    echo "CURL ERROR: " . $error;
} else {
    echo $response;
}
