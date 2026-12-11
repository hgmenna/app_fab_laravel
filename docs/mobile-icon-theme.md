# Icono temporal de FAB Móvil

La variante se configura en `config/mobile.php`. El valor inicial es `christmas-2026`, preparado a partir de la imagen del usuario «Feliz navidad 2026.jpeg». `MobileAppIcons` resuelve los mismos recursos para encabezados, metadatos Apple y manifiesto de instalación.

Los originales `public/fab-mobile/icon-192.png` e `icon-512.png` permanecen intactos. La variante utiliza `icon-navidad-2026-192.png` e `icon-navidad-2026-512.png`, con dimensiones exactas y fondo opaco. Las URLs diferentes permiten detectar el cambio sin depender de reemplazar una imagen almacenada en caché.

## Publicación y restauración

Después de actualizar el repositorio:

```bash
php artisan optimize:clear
```

Para restaurar la identidad habitual, agregar o cambiar en `.env`:

```dotenv
FAB_MOBILE_ICON_THEME=standard
```

Luego ejecutar `php artisan optimize:clear`. Para volver a la variante festiva, utilizar `FAB_MOBILE_ICON_THEME=christmas-2026`. No se cambia `id`, `start_url` ni `scope` de la aplicación y no se crea otra instalación. El navegador o el sistema operativo administran la actualización del icono ya instalado y pueden solicitar confirmación al usuario.

El manifiesto principal se sirve por `/app/manifest.webmanifest`, una ruta dinámica que evita depender de si el hosting entrega archivos estáticos directamente. `/fab-mobile/manifest.webmanifest` conserva compatibilidad a través del controlador de recursos; el archivo original mantiene la definición base de la aplicación.

## Preparación visual

Se utilizó la herramienta integrada de edición de imágenes (`image_gen`), con la imagen del usuario como referencia de edición. El resultado cuadrado se redujo a los tamaños de distribución con remuestreo de alta calidad. No se guardan ni modifican los originales del usuario.

Prompt utilizado:

> Edit target: the attached Christmas greeting poster supplied by the Federación Argentina de Billar. Create ONE square 1024x1024 mobile app icon derived from this poster, not a phone mockup. The icon must remain instantly recognizable when reduced to 192px and 48px. Use the large original FAB crest from the top center of the poster as the dominant centered subject, faithfully preserve its recognizable shield, Argentina blue-white stripes, orange band, billiards symbol, proportions and exact lettering FEDERACIÓN / ARGENTINA / DE BILLAR; do not invent or change the organization's logo. Enlarge this crest to occupy roughly 65-70% of the square and keep all lettering intact. Retain the original poster's warm golden star glow behind the crest, a few evergreen branches with small gold Christmas lights around the lower corners and one tasteful red bow below the shield. Simplify surrounding decorations so the emblem is clean and dominant. Background: deep navy from the poster, subtle warm golden bokeh. Keep essential crest within the centered 75% safe area for circular launcher masks. Remove all the large greeting text, year numbers, bottom banners, repeated tiny crests, cues and billiard balls; those are not suitable for an app icon. Full bleed opaque square, no rounded corners, no border, no added text, no watermark. This is a festive temporary version of the FAB Movil app icon. Preserve the supplied visual identity and photographic decoration style.

## Verificación

`MobilePwaInstallationTest` comprueba ambas variantes, los tamaños de imagen, su publicación a través de Laravel, los metadatos de instalación y la conservación de la identidad. La instalación y el funcionamiento sin conexión se verifican con `tests/JavaScript/mobile-pwa.test.cjs`.
