# Requisitos técnicos

El manifiesto declara Jeedom 4.3 como versión mínima. El plugin no instala automáticamente las herramientas indicadas a continuación.

| Componente | Uso |
| --- | --- |
| Python 3 y su biblioteca estándar | Cliente para el servicio remoto Sector Alarm. |
| PHP CLI y la utilidad `timeout` con `--kill-after` | Worker de fotos y supervisión de capturas. |
| Extensión PHP mbstring | Tratamiento de algunos mensajes de estado y diagnósticos. |
| Extensión PHP ZIP (`ZipArchive`) | Creación de exportaciones de archivos de fotos. |
| Extensión PHP OpenSSL con AES-256-GCM | Cifrado del PIN guardado en la instancia. |

La disponibilidad de las extensiones depende de la instalación Jeedom. La API remota, los permisos de la cuenta y los dispositivos compatibles determinan las funciones disponibles. No se necesita CDN ni gestor de paquetes JavaScript: Panzoom 4.6.2 se incluye localmente bajo licencia MIT.
