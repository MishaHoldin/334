<?php
// success.php
declare(strict_types=1);

// --------- НАСТРОЙКИ ----------
$API_URL       = 'https://traffic-source.com/api/get-form';
$API_KEY       = 'cSGSQcwDF1181KOy'; 
$THANK_YOU_URL = '/thank-you.html';
$DEFAULT_LANG  = 'EN';
// --------------------------------

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method Not Allowed']);
    exit;
}

// Читаем JSON из тела запроса (или form-data как запасной вариант)
$raw = file_get_contents('php://input');
$in  = json_decode($raw, true);
if (!is_array($in)) {
    $in = $_POST;
}
if (!is_array($in)) {
    http_response_code(400);
    echo json_encode(['error' => 'Bad payload']);
    exit;
}

// Вспомогательные
function client_ip(): string {
    if (!empty($_SERVER['HTTP_CLIENT_IP'])) return $_SERVER['HTTP_CLIENT_IP'];
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
        return trim($ips[0]);
    }
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}
function current_funnel_url(): string {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $uri    = $_SERVER['REQUEST_URI'] ?? '/';
    // Лучше сохранять «лендинг, где оставили заявку», передайте его из фронта как form_url при желании
    return $scheme.'://'.$host.'/';
}

// Нормализация входных данных
$firstname = trim((string)($in['first_name'] ?? $in['firstname'] ?? ''));
$lastname  = trim((string)($in['last_name']  ?? $in['lastname']  ?? ''));
$email     = trim((string)($in['email'] ?? ''));
$phone     = trim((string)($in['phone'] ?? ''));
$geo       = strtoupper(substr((string)($in['geo'] ?? ''), 0, 2)) ?: 'UA';
$formUrl   = trim((string)($in['funnel'] ?? current_funnel_url()));
$lang      = strtoupper(trim((string)($in['lang'] ?? $DEFAULT_LANG)));
$ip2       = trim((string)($in['ip'] ?? '')) ?: client_ip();
$cid       = trim((string)($in['cid'] ?? $in['sub_id'] ?? ''));
$comment   = trim((string)($in['comment'] ?? ''));

// Доп. метки (если хотите прокидывать)
$s1 = isset($in['s1']) ? (string)$in['s1'] : '';
$s2 = isset($in['s2']) ? (string)$in['s2'] : '';
$s3 = isset($in['s3']) ? (string)$in['s3'] : '';
$s4 = isset($in['s4']) ? (string)$in['s4'] : '';

// Базовая валидация на бэке (чтобы не слать мусор в CRM)
$missing = [];
foreach ([
    'firstname' => $firstname,
    'lastname'  => $lastname,
    'email'     => $email,
    'phone'     => $phone,
    'geo'       => $geo,
    'funnel'    => $formUrl,
    'lang'      => $lang,
    'ip2'       => $ip2,
] as $k => $v) {
    if ($v === '') $missing[] = $k;
}
if (!empty($missing)) {
    http_response_code(422);
    echo json_encode(['error' => 'Missing required fields', 'fields' => $missing]);
    exit;
}

// Готовим payload под их API
$payload = [
    'key'       => $API_KEY,
    'firstname' => $firstname,
    'lastname'  => $lastname,
    'email'     => $email,
    'phone'     => $phone,
    'geo'       => $geo,
    'funnel'    => $formUrl,
    'lang'      => $lang,
    'ip2'       => $ip2,
];
// Опциональные
if ($cid !== '')     $payload['cid']     = $cid;
if ($comment !== '') $payload['comment'] = $comment;
if ($s1 !== '')      $payload['s1']      = $s1;
if ($s2 !== '')      $payload['s2']      = $s2;
if ($s3 !== '')      $payload['s3']      = $s3;
if ($s4 !== '')      $payload['s4']      = $s4;

// Запрос в CRM
$ch = curl_init($API_URL);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => http_build_query($payload),
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_TIMEOUT        => 20,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
]);
$response = curl_exec($ch);
$errno    = curl_errno($ch);
$error    = curl_error($ch);
$httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($errno) {
    http_response_code(502);
    echo json_encode([
        'error'   => 'Upstream error',
        'details' => $error,
        'http'    => $httpCode
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Разбор ответа CRM
$crm = json_decode((string)$response, true);
if (!is_array($crm)) {
    http_response_code(502);
    echo json_encode([
        'error' => 'Bad CRM response',
        'raw'   => $response
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Подготовим redirect-логику для фронта
// $autologin     = (int)($crm['autologin'] ?? 0);
// $autologinLink = (string)($crm['autologin_link'] ?? '');
// $redirect      = '';

// if ($autologin === 1 && $autologinLink !== '') {
//     // По их правилам — редирект обязателен
//     $redirect = $autologinLink;
// } else {
//     // Не обязателен — дадим ваш fallback, а если CRM прислал свою ссылку, можно её отдать
//     $redirect = $autologinLink !== '' ? $autologinLink : $THANK_YOU_URL;
// }

// Возвращаем фронту структурированный ответ
echo json_encode([
    'status'    => (int)($crm['status'] ?? 0),
    'autologin' => $autologin,
    'redirect'  => $redirect,
    'errors'    => (int)($crm['errors'] ?? 0),
    'id'        => $crm['id'] ?? null,
    'raw'       => $crm, // на всякий случай отдаём полный ответ (можно убрать на проде)
], JSON_UNESCAPED_UNICODE);
