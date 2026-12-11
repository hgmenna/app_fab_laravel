<?php

namespace App\Helpers;

use InvalidArgumentException;

/** Centraliza la variante de iconos de la PWA para instalación, encabezados y pantallas de FAB Móvil. */
final class MobileAppIcons
{
    /**
     * Resuelve una imagen instalada sin sobrescribir el recurso original ni aceptar rutas arbitrarias.
     *
     * @param  int  $size  Tamaño cuadrado publicado: 192 o 512 píxeles.
     * @return string Ruta relativa a public/, apta para asset().
     */
    public static function path(int $size = 192): string
    {
        if (! in_array($size, [192, 512], true)) {
            throw new InvalidArgumentException('Tamaño de icono móvil no publicado.');
        }
        $prefix = config('mobile.icon_theme') === 'christmas-2026' ? 'icon-navidad-2026' : 'icon';

        return 'fab-mobile/'.$prefix.'-'.$size.'.png';
    }

    /** Publica URLs distintas por variante para que el navegador detecte el cambio de icono instalado. */
    public static function manifestIcons(): array
    {
        return array_map(fn (int $size): array => ['src' => asset(self::path($size)), 'sizes' => $size.'x'.$size, 'type' => 'image/png'], [192, 512]);
    }
}
