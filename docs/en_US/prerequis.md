# Technical prerequisites

The manifest declares Jeedom 4.3 as the minimum version. The plugin does not automatically install the tools listed below.

| Component | Use |
| --- | --- |
| Python 3 and its standard library | Client for the remote Sector Alarm service. |
| PHP CLI and the `timeout` utility with `--kill-after` | Photo worker and capture supervision. |
| PHP mbstring extension | Processing some status messages and diagnostics. |
| PHP ZIP extension (`ZipArchive`) | Creating photo archive exports. |
| PHP OpenSSL extension with AES-256-GCM | Encrypting a PIN stored on the instance. |

Extension availability depends on the Jeedom installation. Remote API availability, account permissions and supported devices determine which functions are available. No CDN or JavaScript package manager is required: Panzoom 4.6.2 is bundled locally under the MIT license.
