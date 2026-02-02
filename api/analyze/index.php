<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

function respond(int $code, array $payload): void {
  http_response_code($code);
  echo json_encode($payload, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
  exit;
}

function safe_read_key(): string {
  // 1) .env.php
  $envFile = __DIR__ . DIRECTORY_SEPARATOR . '.env.php';
  if (is_file($envFile)) {
    $k = @include $envFile;
    if (is_string($k) && strlen(trim($k)) > 10) return trim($k);
  }
  // 2) environment variable
  $k = getenv('OPENAI_API_KEY');
  if (is_string($k) && strlen(trim($k)) > 10) return trim($k);
  return '';
}

function client_hash(): string {
  $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
  $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
  $salt = getenv('NEUTRAL_SALT');
  if (!is_string($salt) || strlen($salt) < 12) $salt = 'neutral_default_salt_change_me';
  return hash('sha256', $ip . '|' . $ua . '|' . $salt);
}

function clamp_score($s): int {
  $n = (int)round((float)$s);
  if ($n < 0) $n = 0;
  if ($n > 10) $n = 10;
  return $n;
}

function gibberish_quality(string $text): int {
  $t = trim($text);
  if ($t === '') return 0;
  $len = strlen($t);
  preg_match_all('/[A-Za-z]/', $t, $m1);
  $letters = count($m1[0]);
  preg_match_all('/\s+/', $t, $m2);
  $spaces = count($m2[0]);
  preg_match_all('/[a-z]+/i', strtolower($t), $m3);
  $words = $m3[0];
  $wordCount = count($words);
  $uniqueWords = count(array_unique($words));

  // max repeated char run
  $maxRun = 1; $run = 1;
  for ($i=1; $i<$len; $i++){
    if ($t[$i] === $t[$i-1]) $run++; else $run = 1;
    if ($run > $maxRun) $maxRun = $run;
  }

  preg_match_all('/[aeiou]/i', $t, $mv);
  $vowels = count($mv[0]);
  $vowelRatio = $letters ? ($vowels / $letters) : 0.0;
  $lettersRatio = $len ? ($letters / $len) : 0.0;
  $wordVar = $wordCount ? ($uniqueWords / $wordCount) : 0.0;

  $q = 100;
  if ($len < 25) $q -= 25;
  if ($wordCount < 6) $q -= 25;
  if ($lettersRatio < 0.45) $q -= 20;
  if ($maxRun >= 6) $q -= 35;
  if ($vowelRatio < 0.25) $q -= 20;
  if ($wordVar < 0.35 && $wordCount >= 6) $q -= 10;
  if (preg_match('/^[a-z]+$/i', $t) && $wordCount <= 1) $q -= 60;

  if ($q < 0) $q = 0;
  if ($q > 100) $q = 100;
  return (int)$q;
}

function clarity_from_quality(int $q, int $len): string {
  if ($q < 25 || $len < 15) return 'low';
  if ($q < 55 || $len < 45) return 'medium';
  return 'high';
}

function heuristic_score(string $text, string $category, string $clarity): array {
  $t = strtolower($text);

  // Severity signals by category (very lightweight; AI will override if key exists)
  $signals = [
    'general' => ['danger'=>2, 'threat'=>2, 'attack'=>3, 'hospital'=>4, 'police'=>4, 'emergency'=>5, 'violence'=>4, 'injury'=>4],
    'emotional' => ['panic'=>3, 'suicidal'=>10, 'self-harm'=>10, 'abuse'=>7, 'depressed'=>4, 'anxiety'=>3],
    'legal' => ['court'=>4, 'lawsuit'=>5, 'police'=>4, 'fraud'=>6, 'scam'=>5, 'contract'=>3, 'harassment'=>5],
    'financial' => ['debt'=>4, 'loan'=>3, 'bankrupt'=>7, 'stolen'=>6, 'scam'=>6, 'chargeback'=>3, 'overdraft'=>3],
  ];

  $score = 2;
  foreach (($signals[$category] ?? $signals['general']) as $kw=>$w){
    if (strpos($t, $kw) !== false) $score += $w;
  }

  // clarity adjustment
  if ($clarity === 'high') $score += 1;
  if ($clarity === 'low') $score -= 1;

  $score = clamp_score($score);

  $reasons = [];
  if ($clarity === 'low') $reasons[] = "Low clarity: the description is short or unclear.";
  if ($clarity === 'medium') $reasons[] = "Medium clarity: some details are present.";
  if ($clarity === 'high') $reasons[] = "High clarity: enough context is present.";

  $reasons[] = "This is a local informational estimate (AI unavailable).";

  $missing = ["Who is involved?", "What happened?", "When did it happen?", "What is the main risk or consequence?"];

  return [$score, $reasons, $missing];
}

function call_openai(string $apiKey, string $text, string $category, string $clarity): array {
  $model = getenv('OPENAI_MODEL');
  if (!is_string($model) || trim($model) === '') $model = 'gpt-4o-mini';

  $system = "You are NEUTRAL, a neutral scoring assistant. Return strictly valid JSON only.";
  $rubric = "Task: Score the seriousness/severity of the described situation on a 0–10 scale (0 = unclear/nonsense, 10 = extremely serious). "
          . "Ignore nonsense strings. If the text is too unclear to judge, return score=0 and confidence='low'. "
          . "Return: {score:int 0-10, confidence:'low'|'medium'|'high', summary:string (<=160 chars), reasons:string[2-5], missing:string[2-5]}. "
          . "Be informational. Do not give medical/legal instructions.";

  $payload = [
    "model" => $model,
    "input" => [
      ["role"=>"system","content"=>$system],
      ["role"=>"user","content"=>$rubric . "\n\nCategory: {$category}\nClient clarity: {$clarity}\nText:\n{$text}"]
    ],
    "response_format" => [
      "type" => "json_schema",
      "json_schema" => [
        "name" => "neutral_score",
        "schema" => [
          "type" => "object",
          "additionalProperties" => false,
          "properties" => [
            "score" => ["type"=>"integer","minimum"=>0,"maximum"=>10],
            "confidence" => ["type"=>"string","enum"=>["low","medium","high"]],
            "summary" => ["type"=>"string","maxLength"=>160],
            "reasons" => ["type"=>"array","minItems"=>2,"maxItems"=>5,"items"=>["type"=>"string","maxLength"=>120]],
            "missing" => ["type"=>"array","minItems"=>2,"maxItems"=>5,"items"=>["type"=>"string","maxLength"=>120]]
          ],
          "required" => ["score","confidence","summary","reasons","missing"]
        ],
        "strict" => true
      ]
    ],
    // reduce risk of storing content if supported; harmless if ignored
    "metadata" => ["app" => "neutral"]
  ];

  $ch = curl_init('https://api.openai.com/v1/responses');
  curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
      'Authorization: Bearer ' . $apiKey,
      'Content-Type: application/json'
    ],
    CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),
    CURLOPT_TIMEOUT => 20,
    CURLOPT_CONNECTTIMEOUT => 10
  ]);

  $raw = curl_exec($ch);
  $err = curl_error($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);

  if ($raw === false || $err) {
    throw new Exception("OpenAI request failed");
  }
  if ($code < 200 || $code >= 300) {
    throw new Exception("OpenAI bad status");
  }

  $json = json_decode($raw, true);
  if (!is_array($json)) throw new Exception("OpenAI invalid JSON");

  // Responses API returns output in output[0].content[0].text for json_schema
  $textOut = null;
  if (isset($json['output'][0]['content'][0]['text']) && is_string($json['output'][0]['content'][0]['text'])) {
    $textOut = $json['output'][0]['content'][0]['text'];
  }
  if (!$textOut) throw new Exception("OpenAI missing output");

  $data = json_decode($textOut, true);
  if (!is_array($data)) throw new Exception("OpenAI schema parse failed");

  return $data;
}

// GET => health check
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
  respond(200, ["ok"=>true, "service"=>"NEUTRAL API", "ts"=>time()]);
}

// Only POST JSON
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  respond(405, ["ok"=>false, "error"=>"method_not_allowed"]);
}

$raw = file_get_contents('php://input');
$body = json_decode($raw ?: '', true);
if (!is_array($body)) {
  respond(400, ["ok"=>false, "error"=>"invalid_json"]);
}

$text = (string)($body['text'] ?? '');
$category = (string)($body['category'] ?? 'general');
$category = in_array($category, ['general','emotional','legal','financial'], true) ? $category : 'general';

$trim = trim($text);
$len = strlen($trim);

$q = gibberish_quality($trim);
$clarity = clarity_from_quality($q, $len);

$caseID = substr(hash('sha256', $trim . '|' . microtime(true) . '|' . client_hash()), 0, 10);

if ($len < 10) {
  respond(200, [
    "score" => 0,
    "confidence" => "low",
    "clarity" => "low",
    "caseID" => $caseID,
    "summary" => "Too short — please add a real description.",
    "reasons" => ["Text is too short to analyze reliably."],
    "missing" => ["Who is involved?", "What happened?", "When did it happen?"]
  ]);
}

if ($clarity === 'low' && $q < 35) {
  respond(200, [
    "score" => 0,
    "confidence" => "low",
    "clarity" => "low",
    "caseID" => $caseID,
    "summary" => "Low clarity — please describe the real situation in words.",
    "reasons" => ["Text looks unclear or random.", "Not enough meaningful detail to estimate severity."],
    "missing" => ["Who is involved?", "What happened?", "When did it happen?", "What is the main risk?"]
  ]);
}

$apiKey = safe_read_key();

try {
  if ($apiKey !== '') {
    $ai = call_openai($apiKey, $trim, $category, $clarity);
    $score = clamp_score($ai['score'] ?? 0);
    $confidence = in_array($ai['confidence'] ?? 'low', ['low','medium','high'], true) ? $ai['confidence'] : 'low';

    respond(200, [
      "score" => $score,
      "confidence" => $confidence,
      "clarity" => $clarity,
      "caseID" => $caseID,
      "summary" => (string)($ai['summary'] ?? ''),
      "reasons" => array_values(array_filter((array)($ai['reasons'] ?? []), 'is_string')),
      "missing" => array_values(array_filter((array)($ai['missing'] ?? []), 'is_string')),
    ]);
  }
} catch (Throwable $e) {
  // fall back below
}

// Fallback heuristic
[$score, $reasons, $missing] = heuristic_score($trim, $category, $clarity);
respond(200, [
  "score" => $score,
  "confidence" => "low",
  "clarity" => $clarity,
  "caseID" => $caseID,
  "summary" => "Local informational estimate (AI unavailable).",
  "reasons" => $reasons,
  "missing" => $missing
]);
