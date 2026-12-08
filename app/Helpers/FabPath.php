<?php

namespace App\Helpers;

/** Resuelve rutas de identidad y documentos desde la raíz pública configurada para la instalación. */
class FabPath
{
    /**
     * Resuelve el directorio raíz utilizado para ubicar los recursos de la aplicación.
     */
    public static function root(): string
    {
        return config('fab.paths.public_root');
    }

    /**
     * Convierte una ruta de recurso en una ruta absoluta dentro del contexto configurado.
     */
    public static function absolute(?string $relative): string
    {
        if (!$relative) {
            return self::root(); // fallback seguro
        }

        return self::root() . '/' . ltrim($relative, '/');
    }

    /**
     * Resuelve el recurso de logo correspondiente a la identidad de la aplicación.
     */
    public static function logo(): string
    {
        return self::absolute(config('fab.paths.logo'));
    }

    /**
     * Resuelve el recurso de pie utilizado en documentos y publicaciones.
     */
    public static function footer(): string
    {
        return self::absolute(config('fab.paths.footer'));
    }

    /**
     * Resuelve el directorio de documentos o recursos asociados a pagos.
     */
    public static function pagos(string $file = ''): string
    {
        $base = self::absolute(config('fab.paths.pagos'));
        return $file ? "{$base}/{$file}" : $base;
    }

    /**
     * Resuelve el directorio de documentos o recursos asociados a inscripciones.
     */
    public static function inscripciones(string $file = ''): string
    {
        $base = self::absolute(config('fab.paths.inscripciones'));
        return $file ? "{$base}/{$file}" : $base;
    }
}

