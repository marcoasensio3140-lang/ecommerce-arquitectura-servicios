<?php
//servicio de IA: descripciones y recomendaciones con IA
//cadena de proveedores (si uno falla por cuota/saturación, pasa al siguiente):
//  1)gemini(Google)
//  2)groq      
//  3)openrouter
//  4)reespaldo local (sin IA, usa el catalogo real de la base de datos)

//ademas las respuestas exitosas se guardan en cache para no gastar cuota en pedidos repetidos
require __DIR__ . '/../compartido/bootstrap.php';
init_api('POST');
require_method('POST');
$usuario = require_token();

const IA_DEADLINE_SECONDS = 45;   //max total (nginx corta a los 60 s)
const IA_HTTP_TIMEOUT     = 12;   //max por intento

function env_str(string $name, string $default = ''): string
{
    $v = getenv($name);
    return ($v === false || trim($v) === '') ? $default : trim($v);
}

//POST JSON con file_get_contents -> devuelve [codigoHttp, cuerpoDecodificado|null]
function http_post_json(string $url, array $headers, array $body): array
{
    $ctx = stream_context_create(['http' => [
        'method'        => 'POST',
        'header'        => implode("\r\n", array_merge(['Content-Type: application/json'], $headers)) . "\r\n",
        'content'       => json_encode($body, JSON_UNESCAPED_UNICODE),
        'timeout'       => IA_HTTP_TIMEOUT,
        'ignore_errors' => true,
    ]]);
    $raw = @file_get_contents($url, false, $ctx);
    $status = 0;
    foreach ($http_response_header ?? [] as $h) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) $status = (int)$m[1];
    }
    return [$status, $raw === false ? null : json_decode($raw, true)];
}

//ejecuta $call hasta 2 veces si el error es transitorio (429 cuota / 5xx saturacion)
function with_retry(callable $call, float $deadline): ?string
{
    for ($i = 0; $i < 2; $i++) {
        if (microtime(true) > $deadline) return null;
        [$status, $texto] = $call();
        if ($texto !== null) return $texto;
        if (!in_array($status, [0, 429, 500, 503], true)) return null;   // error permanente: no reintentar
        usleep(800000);
    }
    return null;
}

function ask_gemini(string $key, string $model, string $prompt, float $deadline): ?string
{
    return with_retry(function () use ($key, $model, $prompt) {
        
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent';
        [$status, $res] = http_post_json($url, ['x-goog-api-key: ' . $key],
            ['contents' => [['parts' => [['text' => $prompt]]]]]);
        if (isset($res['error'])) {
            error_log("servicio-ia gemini[$model] HTTP $status: " . ($res['error']['message'] ?? 'error'));
            return [$status, null];
        }
        foreach ($res['candidates'][0]['content']['parts'] ?? [] as $part) {
            if (isset($part['text']) && empty($part['thought']) && trim($part['text']) !== '') {
                return [$status, $part['text']];
            }
        }
        error_log("servicio-ia gemini[$model] HTTP $status: respuesta sin texto");
        return [$status, null];
    }, $deadline);
}

//groq y openrouter hablan el mismo formato
function ask_openai_compat(string $label, string $baseUrl, string $key, string $model, string $prompt, float $deadline): ?string
{
    return with_retry(function () use ($label, $baseUrl, $key, $model, $prompt) {
        [$status, $res] = http_post_json($baseUrl . '/chat/completions', ['Authorization: Bearer ' . $key], [
            'model'    => $model,
            'messages' => [['role' => 'user', 'content' => $prompt]],
        ]);
        $txt = $res['choices'][0]['message']['content'] ?? null;
        if (is_string($txt) && trim($txt) !== '') return [$status, $txt];
        error_log("servicio-ia $label[$model] HTTP $status: " . ($res['error']['message'] ?? 'respuesta sin texto'));
        return [$status, null];
    }, $deadline);
}

//entrada
$geminiKey     = env_str('GEMINI_API_KEY');
$groqKey       = env_str('GROQ_API_KEY');
$openrouterKey = env_str('OPENROUTER_API_KEY');
if ($geminiKey === '' && $groqKey === '' && $openrouterKey === '') {
    json_out(503, ['status' => 'error', 'message' => 'El servicio de IA no tiene ninguna API key configurada (GEMINI_API_KEY, GROQ_API_KEY u OPENROUTER_API_KEY)']);
}

$data   = read_json();
$accion = $data['accion'] ?? 'generar_descripcion';
$texto  = trim((string)($data['texto'] ?? ''));
if ($texto === '') {
    json_out(400, ['status' => 'error', 'message' => 'Falta el campo texto']);
}
$texto = mb_substr($texto, 0, 200);   // evita prompts gigantes

//redactar descripciones es parte de la gestion de inventario: solo administradores
//las recomendaciones de compra las puede pedir cualquier usuario
if ($accion === 'generar_descripcion' && ($usuario['rol'] ?? 'usuario') !== 'admin') {
    json_out(403, ['status' => 'error', 'message' => 'Acceso denegado: solo los administradores pueden generar descripciones']);
}

$productos = [];
if ($accion === 'generar_descripcion') {
    $prompt = "Actúa como un redactor de e-commerce. Escribe una descripción comercial breve, persuasiva y profesional (máximo 25 palabras) para el siguiente producto de una tienda universitaria: '$texto'.";
} else {
    $productos = db()->query('SELECT nombre, precio, descripcion FROM productos WHERE stock > 0')->fetchAll(PDO::FETCH_ASSOC);
    $catalogoJson = json_encode($productos, JSON_UNESCAPED_UNICODE);
    $prompt = "Eres el asistente virtual de una tienda universitaria. Este es nuestro catálogo disponible: $catalogoJson. El cliente busca: '$texto'. Recomiéndale en máximo 35 palabras cuál producto del catálogo le conviene más y por qué.";
}

//cache, evita gastar cuota en pedidos repetidos

$cacheFile = sys_get_temp_dir() . '/svc_ia_' . sha1($prompt) . '.json';
$ttl = ($accion === 'generar_descripcion') ? 3600 : 600;

if (is_file($cacheFile) && (time() - filemtime($cacheFile)) < $ttl) {
    $c = json_decode((string)file_get_contents($cacheFile), true);

    if (is_array($c) && !empty($c['resultado'])) {
        json_out(200, ['status' => 'success', 'modelo' => $c['modelo'] . ' (caché)', 'resultado' => $c['resultado']]);
    }
}

//cadena de proveedores
$deadline = microtime(true) + IA_DEADLINE_SECONDS;
$intentos = [];
if ($geminiKey !== '') {
    foreach (explode(',', env_str('GEMINI_MODELS', 'gemini-3.5-flash-lite,gemini-3.8-flash')) as $m) {
        $m = trim($m);
        if ($m !== '') $intentos[] = ["gemini:$m", fn() => ask_gemini($geminiKey, $m, $prompt, $deadline)];
    }
}
if ($groqKey !== '') {
    $m = env_str('GROQ_MODEL', 'llama-3.3-70b-versatile');
    $intentos[] = ["groq:$m", fn() => ask_openai_compat('groq', 'https://api.groq.com/openai/v1', $groqKey, $m, $prompt, $deadline)];
}
if ($openrouterKey !== '') {
    $m = env_str('OPENROUTER_MODEL', 'meta-llama/llama-3.3-70b-instruct:free');
    $intentos[] = ["openrouter:$m", fn() => ask_openai_compat('openrouter', 'https://openrouter.ai/api/v1', $openrouterKey, $m, $prompt, $deadline)];
}

$textoIA = null;
$modeloUsado = '';
foreach ($intentos as [$nombre, $fn]) {
    $textoIA = $fn();
    if ($textoIA !== null) { $modeloUsado = $nombre; break; }
}

if ($textoIA !== null) {
    @file_put_contents($cacheFile, json_encode(['modelo' => $modeloUsado, 'resultado' => trim($textoIA)], JSON_UNESCAPED_UNICODE));
    json_out(200, ['status' => 'success', 'modelo' => $modeloUsado, 'resultado' => trim($textoIA)]);
}

//respaldo local(sin IA)
error_log('servicio-ia: todos los proveedores fallaron, se usa el respaldo local');
if ($accion === 'generar_descripcion') {
    $textoIA = "Artículo universitario oficial '$texto', confeccionado con materiales de alta resistencia y diseño ergonómico ideal para la cursada diaria.";
} else {
    
    //recomendacion real con el catalogo: primero busca coincidencias con las palabras del cliente
    $palabras = array_filter(preg_split('/\s+/', mb_strtolower($texto)), fn($w) => mb_strlen($w) >= 3);
    $elegido = null;
    foreach ($productos as $p) {
        $hay = mb_strtolower($p['nombre'] . ' ' . $p['descripcion']);
        foreach ($palabras as $w) {
            if (str_contains($hay, $w)) { $elegido = $p; break 2; }
        }
    }
    $elegido ??= $productos[0] ?? null;
    $textoIA = $elegido
        ? sprintf("Te recomendamos «%s» ($%s): %s", $elegido['nombre'], number_format((float)$elegido['precio'], 0, ',', '.'), $elegido['descripcion'])
        : 'Por ahora no hay productos con stock disponible.';
}
json_out(200, ['status' => 'success', 'modelo' => 'fallback-local', 'resultado' => trim($textoIA)]);
