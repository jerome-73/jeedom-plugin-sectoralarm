# Sector Alarm para Jeedom

Este plugin comunitario conecta una o varias centrales Sector Alarm con Jeedom. Utiliza el servicio remoto de Sector Alarm para consultar los estados disponibles y ejecutar las acciones permitidas por la cuenta. No es un plugin oficial de Sector Alarm.

## Instalación y actualizaciones

Instala el plugin desde el Market de Jeedom o desde una fuente Git autorizada y actívalo en Jeedom. Después de una actualización, revisa los ajustes de cada central y abre el panel Sector Alarm. Las actualizaciones pueden añadir comandos estándar que falten o reparar plantillas visuales sin borrar los históricos ni los nombres personalizados existentes.

## Añadir una central

En el panel Sector Alarm, crea o selecciona un equipo central de Jeedom y abre sus ajustes. Introduce el correo electrónico y la contraseña de Sector Alarm para esa central. Las credenciales se configuran por separado para cada equipo central.

Por defecto, se solicita el PIN en cada acción de armado o desarmado. El modo «Sin solicitar PIN» guarda un PIN cifrado en la instancia Jeedom. Si desactivas este modo y guardas, se elimina el PIN almacenado. Utiliza esta opción solo si el acceso a Jeedom y la protección del servidor están adecuadamente restringidos.

Ejecuta el descubrimiento para vincular la central remota y crear los equipos compatibles. Si activas el modo «Solo central», el plugin vincula la central sin descubrir ni actualizar los dispositivos secundarios.

## Centrales y dispositivos

El panel muestra las instalaciones, los estados conocidos y los dispositivos descubiertos. Los comandos disponibles dependen de los datos proporcionados por Sector Alarm y del tipo de equipo. Pueden incluir armado total, armado parcial, desarmado e información del dispositivo.

Algunos dispositivos no proporcionan directamente un estado de conexión. En ese caso, el panel puede mostrar una estimación basada en observaciones recientes; no es un estado comunicado por el propio dispositivo.

Jeedom gestiona los identificadores de los comandos, los nombres de los equipos y los históricos. La traducción de la interfaz no sustituye los nombres personalizados existentes.

## Fotos de cámaras

Para las cámaras compatibles, un comando solicita una foto. El plugin conserva las fotos archivadas localmente en Jeedom y permite consultarlas desde las interfaces Desktop y Mobile. Las acciones de descarga y eliminación están disponibles en las vistas de administración correspondientes.

La eliminación de fotos archivadas es definitiva. Comprueba el alcance mostrado antes de confirmar una eliminación global desde los ajustes de la central.

## Acceso y seguridad

Limita los ajustes de las centrales y las acciones de administración a usuarios Jeedom autorizados. No compartas capturas ni registros que contengan credenciales, PIN, tokens o fotos privadas. Los comandos de alarma se envían al servicio Sector Alarm y pueden afectar a una instalación real; comprueba la central seleccionada antes de actuar.

El comportamiento depende de las capacidades de la cuenta y de la API remota. Un error de conexión no significa que haya cambiado el estado real de la alarma.

El plugin se ofrecerá gratuitamente en el Market. El apoyo a su mantenimiento es voluntario: [Liberapay — jerome-73](https://liberapay.com/jerome-73/). Las donaciones no dan acceso adicional ni ventajas.

## Ayuda e informes

Al comunicar un problema, indica las versiones del plugin y de Jeedom, los pasos realizados y el mensaje observado. Elimina las credenciales y los datos privados. Consulta las páginas de [seguridad](security.md) y [requisitos técnicos](prerequis.md).
