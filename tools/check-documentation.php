<?php

/** Auditoría de sólo lectura de PHPDoc en las declaraciones propias de app/; ejecutar con php tools/check-documentation.php. */

/** Obtiene el texto de un token sin depender de que sea léxico o un carácter delimitador. */
function documentationTokenText(array|string $token): string
{
    return is_array($token) ? $token[1] : $token;
}

/**
 * Comprueba el comentario asociado a una declaración, atravesando sus modificadores y atributos PHP.
 *
 * @param  array  $tokens  Tokens completos del archivo analizado.
 * @param  int  $index  Posición de class, interface, trait, enum o function.
 */
function declarationHasDocumentation(array $tokens, int $index): bool
{
    $modifiers = [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_ABSTRACT, T_FINAL, T_READONLY];
    for ($i = $index - 1; $i >= 0; $i--) {
        $token = $tokens[$i];
        if (is_array($token) && ($token[0] === T_WHITESPACE || $token[0] === T_COMMENT || in_array($token[0], $modifiers, true))) {
            continue;
        }
        if ($token === ']') {
            $depth = 1;
            while (--$i >= 0 && $depth > 0) {
                if ($tokens[$i] === ']') {
                    $depth++;
                } elseif ($tokens[$i] === '[' || (is_array($tokens[$i]) && $tokens[$i][0] === T_ATTRIBUTE)) {
                    $depth--;
                }
            }
            $i++; // El recorrido exterior continúa antes del atributo completo.

            continue;
        }

        return is_array($token) && $token[0] === T_DOC_COMMENT && preg_match('/[\p{L}]/u', $token[1]) === 1;
    }

    return false;
}

$root = dirname(__DIR__);
$directory = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/app', FilesystemIterator::SKIP_DOTS));
$missing = [];
$declarations = 0;
$properties = 0;
foreach ($directory as $file) {
    if ($file->getExtension() !== 'php') {
        continue;
    }
    $tokens = token_get_all(file_get_contents($file->getPathname()), TOKEN_PARSE);
    $parentheses = 0;
    foreach ($tokens as $index => $token) {
        if ($token === '(') {
            $parentheses++;
        } elseif ($token === ')') {
            $parentheses--;
        }
        // Las propiedades promovidas son parámetros del constructor; aquí se controlan las declaraciones del cuerpo de clase.
        if (is_array($token) && $parentheses === 0 && in_array($token[0], [T_PUBLIC, T_PROTECTED, T_PRIVATE], true)) {
            $member = $index + 1;
            while (isset($tokens[$member]) && $tokens[$member] !== ';' && $tokens[$member] !== '{') {
                if (is_array($tokens[$member]) && in_array($tokens[$member][0], [T_FUNCTION, T_CONST], true)) {
                    break;
                }
                if (is_array($tokens[$member]) && $tokens[$member][0] === T_VARIABLE) {
                    $properties++;
                    if (! declarationHasDocumentation($tokens, $index)) {
                        $missing[] = substr($file->getPathname(), strlen($root) + 1).':'.$token[2].' '.$tokens[$member][1];
                    }
                    break;
                }
                $member++;
            }
        }
        if (! is_array($token) || ! in_array($token[0], [T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM, T_FUNCTION], true)) {
            continue;
        }
        $next = $index + 1;
        while (isset($tokens[$next]) && ((is_array($tokens[$next]) && $tokens[$next][0] === T_WHITESPACE) || documentationTokenText($tokens[$next]) === '&')) {
            $next++;
        }
        if (! isset($tokens[$next]) || ! is_array($tokens[$next]) || $tokens[$next][0] !== T_STRING) {
            continue; // Las funciones y clases anónimas se explican junto al bloque consumidor.
        }
        $declarations++;
        if (! declarationHasDocumentation($tokens, $index)) {
            $missing[] = substr($file->getPathname(), strlen($root) + 1).':'.$token[2].' '.$tokens[$next][1];
        }
    }
}
echo json_encode(['declarations' => $declarations, 'properties' => $properties, 'missing' => $missing], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).PHP_EOL;
exit($missing ? 1 : 0);
