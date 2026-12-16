# FICHAJE — Sitio oficial

Sitio estático (HTML + CSS + JS, sin dependencias) listo para cualquier hosting. Mobile-first, SEO técnico, Open Graph, JSON-LD, formulario funcional, GA4 opcional y panel de administración.

## Estructura
```
index.html            ← generado (no editar a mano)
src/template.html     ← diseño y código
content/site.json     ← TODO el contenido: música, videos, fotos, shows, bio, enlaces
build.py              ← genera index.html, sitemap.xml y robots.txt
src/make_epk.py       ← regenera epk/FICHAJE-EPK.pdf desde site.json
admin/                ← panel Decap CMS (editar contenido sin código)
assets/img/           ← fotos (og.jpg 1200×630 para compartir en redes)
epk/                  ← press kit PDF y carpeta de fotos descargables
```

## Antes de publicar (5 minutos)
Edita `content/site.json` → `config`:
- `siteUrl`: tu dominio (actual: https://fchj.studio)
- `spotifyArtistId`: el ID del perfil de Spotify (open.spotify.com/artist/**ID**). Activa el enlace directo.
- `youtubeChannelUrl`, `tiktokUrl`: URLs oficiales.
- `formEndpoint`: crea un formulario gratis en formspree.io y pega su URL (https://formspree.io/f/xxxx). Sin esto, el formulario usa `contactEmail` (mailto) o remite a Instagram.
- `ga4Id`: ID de medición de Google Analytics 4 (G-XXXXXXX). Registra clics a plataformas y envíos del formulario (`generate_lead`) como conversiones.
- `heroImage` / `heroVideo`: foto o video (mp4 corto, <8 MB) de portada, p. ej. `assets/img/hero.jpg`.
- Sube `assets/img/og.jpg` (1200×630) para la vista previa al compartir.

Luego: `python3 build.py` y `python3 src/make_epk.py`.

## Fotos (ya incluidas: 10 fotos de @fichaje.als; para cambiarlas, 2 pasos)
1. Guarda las fotos elegidas (solo con autorización del artista/fotógrafo) en `assets/img/galeria/`. La primera en orden alfabético será la portada; llámala `00-portada.jpg` para elegirla.
2. Ejecuta `python3 tools/fotos.py && python3 build.py`. El script optimiza las fotos (WebP 1600px), crea la imagen para redes (og.jpg), arma la galería con visor ampliado y **ajusta el color de acento a los tonos de las fotos**.
En `config.photoLook` elige el tratamiento: `warm` (cálido cinematográfico), `bw` (blanco y negro) o `color`.

## Reproductor de Spotify
Pega el ID del artista en `config.spotifyArtistId` (en la app: perfil del artista → Compartir → Copiar enlace; el ID es lo que va después de `/artist/`). La sección "Dale play" muestra entonces el reproductor oficial con sus canciones más escuchadas. Sin ID muestra la lista de temas más escuchados con enlaces.

## Contenido
- **Videos:** añade `{ "title": "...", "id": "ID_YOUTUBE", "kind": "Videoclip oficial" }` en `videos`. El primero queda destacado.
- **Galería:** `{ "src": "assets/img/foto1.jpg", "alt": "...", "caption": "..." }` (solo fotos con autorización).
- **Shows:** `{ "date": "2026-12-20", "city": "Quito", "country": "Ecuador", "venue": "...", "tickets": "https://..." }`. Las fechas pasadas se ocultan solas.
- **Reproductores:** en `featured`/`highlights` pega `spotifyEmbed` (https://open.spotify.com/embed/album/ID) o `appleEmbed`.
- **Portadas:** campo `cover` con la ruta de la imagen.

## Publicación
El sitio se publica en Hostinger desde GitHub (edgarortiz321/fichaje-web, rama main) con implementación automática: cada push a main se publica solo en https://fchj.studio.

## Beats y producción
- La sección Producción se edita en `content/site.json` → `production`.
- La tienda de beats se administra en **https://fchj.studio/beats-admin/** (contraseña; se cambia desde el mismo panel). Ahí se suben previews MP3 (máx. 20 MB) con portada, BPM, tono y estilos; se ocultan, se marcan como vendidos, se reordenan o se eliminan.
- Los beats NO están en GitHub: se guardan en el servidor en `domains/fchj.studio/fichaje-beats/` (fuera de public_html, para que los despliegues no los borren). Si esa carpeta no tiene permisos, se usa `public_html/beats-data/` protegida. Haz copia de esa carpeta de vez en cuando.
- Sube solo previews con tag de voz: lo que se reproduce en la web se puede grabar.
- El botón Consultar ofrece Instagram, formulario y, si se completa `config.whatsapp` (número con código de país, ej. 5491112345678), WhatsApp con el mensaje listo.

## Versión en inglés
Duplica `content/site.json` como `content/site.en.json`, genera `/en/index.html` con `lang="en"` y descomenta la etiqueta `hreflang="en"` del `<head>`.

## Datos verificados (nov 2026)
Discografía tomada de Apple Music (artista 1602309567), Qobuz (TUCUMÁN 446, 27/11/2025, New Sound Society, 13 temas, prod. Donyy) y Shazam (Todo que ver, 26/02/2026, DIEM V, Fiebre & FICHAJE). Biografía según la información del artista. No se publicaron cifras de reproducciones, premios ni fechas de shows. **Falta confirmar:** fecha y enlace de BASTAPAPA, ID de Spotify, canal de YouTube, TikTok y email de contacto.

## Promo FCHJ STASH KIT (códigos de un solo uso)
Todo se maneja desde **fchj.studio/beats-admin → "Stash Kit (códigos)"** (misma contraseña del panel de beats). Nada de esto vive en el repositorio: los códigos y el .zip se guardan en la carpeta privada del servidor.
1. **Subir el kit** (.zip). Se sube por partes, así que puede pesar lo que sea.
2. **Generar códigos** (formato `FCHJ-XXXX-XXXX`, sin letras confusas como O/0 o I/1).
3. **Activar promo** → aparece la sección "Descarga FCHJ STASH KIT VOL.1" en la web y el enlace "Stash Kit" en el menú. Pausar la oculta al instante.
4. Por cada fan que cumple los pasos: **"Dar el siguiente código"** → copia el mensaje y pégalo en el DM. El enlace ya trae el código puesto.
- Cada código se canjea **una sola vez**. Al canjear recibe un enlace de 48 h con 3 intentos (reanudables) por si se corta. Si alguien no pudo descargar, usa **Liberar** en su código y podrá canjearlo de nuevo.
- Probar sin publicar: con la sesión del panel abierta, entra a `fchj.studio/?stash=1`.
- Textos de la sección (etiqueta y pasos): `content/site.json` → `stash`.
