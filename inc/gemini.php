<?php
/* MJ Shopping Time — conexión con Gemini (Google) para el asistente SiriTime.
   La clave vive solo en datos/ajustes.php y solo viaja del servidor a Google;
   nunca se manda al navegador. */
declare(strict_types=1);

/**
 * Llama a Gemini. $ruta es lo que va después de /v1beta/ (por ejemplo "models/x:generateContent").
 * Devuelve: ['http' => código, 'datos' => respuesta decodificada, 'estado' => estado de error de Google o de la conexión].
 */
function gemini_llamar(string $metodo, string $ruta, ?array $cuerpo, string $clave, int $espera = 25): array
{
    if (!function_exists('curl_init')) return ['http' => 0, 'datos' => [], 'estado' => 'SIN_CURL'];
    $ch = curl_init(MIMI_GEMINI_BASE . $ruta);
    $opciones = [
        CURLOPT_CUSTOMREQUEST => $metodo,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_TIMEOUT => $espera,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', 'x-goog-api-key: ' . $clave],
    ];
    if ($cuerpo !== null) {
        $opciones[CURLOPT_POSTFIELDS] = json_encode($cuerpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    curl_setopt_array($ch, $opciones);
    $texto = curl_exec($ch);
    $http = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error_red = curl_errno($ch);

    if ($texto === false || $error_red) return ['http' => 0, 'datos' => [], 'estado' => $error_red === CURLE_OPERATION_TIMEDOUT ? 'TIEMPO' : 'RED'];
    $datos = json_decode((string) $texto, true);
    if (!is_array($datos)) $datos = [];
    $estado = $http === 200 ? '' : (string) ($datos['error']['status'] ?? ('HTTP_' . $http));
    if ($http !== 200) {
        // Para la dueña o el técnico: queda en el registro del servidor, sin la clave.
        error_log('[MJ Shopping Time] Gemini respondió ' . $http . ' ' . $estado . ': ' . mb_substr((string) ($datos['error']['message'] ?? ''), 0, 200));
    }
    return ['http' => $http, 'datos' => $datos, 'estado' => $estado];
}

/**
 * Revisa que la clave funcione y que el modelo exista (no gasta respuestas).
 * tipo: ok | clave (Google no la aceptó) | modelo | limite | red | curl
 */
function gemini_probar(string $clave): array
{
    $r = gemini_llamar('GET', 'models/' . rawurlencode(MIMI_GEMINI_MODELO_LIGERO), null, $clave, 12);   // el que SiriTime usa primero
    if ($r['http'] === 200) return ['tipo' => 'ok', 'mensaje' => 'La clave funciona. SiriTime está lista para contestar.'];
    if ($r['estado'] === 'SIN_CURL') return ['tipo' => 'curl', 'mensaje' => 'El servidor no tiene activada la conexión que necesita el asistente (cURL). Pide a tu hosting que la active.'];
    if ($r['http'] === 0) return ['tipo' => 'red', 'mensaje' => 'No se pudo conectar con Google para revisar la clave. Intenta de nuevo en un momento.'];
    if ($r['http'] === 404) return ['tipo' => 'modelo', 'mensaje' => 'La clave parece correcta, pero Google no reconoce el modelo configurado. Avisa a quien te hizo la página.'];
    if ($r['http'] === 429) return ['tipo' => 'limite', 'mensaje' => 'La clave funciona, pero por ahora se acabó el uso gratuito. Vuelve a probar más tarde.'];
    if ($r['http'] >= 500) return ['tipo' => 'red', 'mensaje' => 'Google no respondió bien en este momento. Intenta de nuevo en un rato.'];
    return ['tipo' => 'clave', 'mensaje' => 'Google no aceptó la clave. Revisa que la copiaste completa, sin espacios.'];
}

/** Saca el texto de la respuesta de Gemini (sin las partes de "pensamiento"). */
function gemini_texto(array $datos): string
{
    $partes = $datos['candidates'][0]['content']['parts'] ?? [];
    $out = '';
    if (is_array($partes)) {
        foreach ($partes as $p) {
            if (!is_array($p) || !empty($p['thought'])) continue;
            if (isset($p['text']) && is_string($p['text'])) $out .= $p['text'];
        }
    }
    return trim($out);
}
