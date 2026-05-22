<?php
ob_clean(); // Clears any whitespace
header('Content-Type: application/json');

$data = json_decode(file_get_contents('php://input'), true);
$userMessage = $data['message'] ?? '';

if (empty($userMessage)) {
    echo json_encode(['reply' => 'No message received']);
    exit;
}

$apiKey = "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"; // Ensure this starts with gsk_
$url = "https://api.groq.com/openai/v1/chat/completions";

// ─── UPDATED PAYLOAD FOR GROQ ──────────────────────────────────────────
$payload = [
    "model" => "llama-3.3-70b-versatile",
    "messages" => [
        [
            "role" => "system", 
            "content" => "You are Basira AI, a helpful health and sustainability assistant for a product analysis website."
        ],
        [
            "role" => "user", 
            "content" => $userMessage
        ]
    ],
    "temperature" => 0.7
];

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/json',
    'Authorization: Bearer ' . $apiKey
]);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false); 
curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err = curl_error($ch);
curl_close($ch);

if ($err) {
    echo json_encode(['reply' => "Connection Error: $err"]);
} elseif ($httpCode !== 200) {
    $resData = json_decode($response, true);
    $errorMsg = $resData['error']['message'] ?? "Error code: $httpCode";
    echo json_encode(['reply' => "AI Error: $errorMsg"]);
} else {
    $resData = json_decode($response, true);
    // ─── UPDATED RESPONSE PARSING ──────────────────────────────────────
    $reply = $resData['choices'][0]['message']['content'] ?? "No response from AI.";
    echo json_encode(['reply' => $reply]);
}