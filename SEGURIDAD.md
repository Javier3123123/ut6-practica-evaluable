# Seguridad de las devoluciones · Javier San Juan

Práctica evaluable UT6 «Securiza tu CRUD». Código vulnerable en `inicial/`, versión segura en `solucion/`,
restricciones en `bd/04_restricciones_devoluciones.sql`. Las funciones comunes están en `solucion/seguridad.php`.

## Modelo de amenazas

Actores: **cliente** (Ana, Luis: ve y gestiona sus devoluciones), **administrador** (aprueba o rechaza) y
**atacante** (otro cliente con sesión, o una web ajena que usa la sesión de la víctima).
Activos: datos de las devoluciones, dinero de las cuentas (tienda id 3 y clientes), stock y la propia base de datos.

| Activo | Amenaza | Contramedida implantada | Dónde (fichero) | Riesgo residual |
|---|---|---|---|---|
| Toda la BD (hashes, saldos) | Inyección SQL en el filtro `estado` (A05) | Sentencia preparada (`d.estado = ?`) y lista blanca `ESTADOS_DEVOLUCION`: un valor raro se ignora | devoluciones.php · seguridad.php | Bajo |
| Toda la BD (hashes, saldos) | Inyección ciega en el `orden` (ORDER BY no se puede parametrizar) | Lista blanca `ORDENES_DEVOLUCION`: el usuario elige una clave y el SQL lo pone el servidor | devoluciones.php · seguridad.php | Bajo |
| Estado de las devoluciones | Inyección en `id` y `decision` al cancelar/resolver | Sentencias preparadas; `id` validado como entero; `decision` en lista blanca (422) | devolucion_cancelar.php · devolucion_resolver.php | Bajo |
| Sesión del administrador | XSS almacenado en el motivo (`<script>` de Luis) | `e()` (htmlspecialchars + ENT_QUOTES) en todas las salidas; CSP `script-src 'none'` como segunda barrera | devoluciones.php · devolucion_ver.php · devolucion_nueva.php · seguridad.php | Bajo |
| Devoluciones de otros clientes | IDOR en devolucion_ver.php (`?id=1`) | Comprobación de propietario (404) y registro `idor_bloqueado` | devolucion_ver.php · seguridad.php (`exigir_propietario`) | Bajo |
| Devoluciones de otros clientes | Cancelar la de otro (IDOR + CSRF por GET) | Solo POST (405), token CSRF (419), propietario (404) y `usuario_id` en el WHERE | devolucion_cancelar.php | Bajo |
| Acciones del usuario | CSRF desde otra web | Token por sesión en todos los formularios POST (`csrf_campo`/`exigir_csrf`) y cookie `SameSite=Strict` | seguridad.php · todos los formularios | Bajo |
| Productos de otros / stock | Devolver una línea ajena, unidades negativas o de más | Línea del cliente (404), unidades entre 1 y las que quedan, motivo 10–300 (422 por campo) | devolucion_nueva.php | Bajo |
| Integridad de los datos | Datos inválidos que escapan a PHP (otra página, carrera) | `bd/04`: CHECK de cantidad, estado y motivo; UNIQUE de una pendiente por línea; error traducido | bd/04 · seguridad.php (`traducir_error_bd`) | Bajo |
| Dinero y stock | Operación a medias si algo falla (A10) | Transacción con `rollBack` en el `catch`; 500 genérico y detalle en el log | devolucion_resolver.php | Bajo |
| Dinero de la tienda | Doble reembolso (aprobar dos veces o en paralelo) | `SELECT … FOR UPDATE`, `UPDATE … AND estado='pendiente'` (409) y referencia UNIQUE `devolucion-<id>` | devolucion_resolver.php | Bajo |
| Funciones de administración | Escalada de privilegios (rol cacheado en `$_SESSION`) | Rol leído de la BD en cada petición (`es_admin`/`exigir_admin`, 403 + registro) | seguridad.php · devolucion_resolver.php · devoluciones.php | Bajo |
| Cuentas de usuario | Fuerza bruta y claves en MD5 (A04, A07) | Argon2id con migración de MD5 al entrar; bloqueo 15 min tras 5 fallos (429); mensaje genérico | login.php | Medio: el bloqueo por cuenta permite bloquear a la víctima a propósito |
| Sesión | Robo o fijación de sesión | Cookie HttpOnly + SameSite=Strict, `use_strict_mode`, `session_regenerate_id` al entrar, caducidad 30 min | seguridad.php · login.php | Medio hasta usar HTTPS (cookie `Secure`) |
| Credenciales de la BD | Credenciales en el código / usuario root (A02) | `.env` fuera de Git y bloqueado por `.htaccess`; usuario `ut6_app` con permisos mínimos | seguridad.php · .env.example · .htaccess | Bajo |
| Detección de ataques | Ataques que pasan desapercibidos (A09) | `data/seguridad.log`: IDOR, CSRF, 403, 409, logins, errores (sin claves ni tokens) | seguridad.php (`registrar_evento`) | Bajo |

## Evidencias (una por ataque)

Preparación: importar `bd/02` y `bd/03` (para `inicial/`) o `02`, `03` y `04` (para `solucion/`).
En `inicial/` la sesión se inicia con `inicial/login.php`; en `solucion/`, con `solucion/login.php` (que pide token CSRF):

```bat
:: inicial (cookie PHPSESSID en ana.txt)
curl.exe -c ana.txt -d email=ana@centro.es -d clave=Ana12345 http://localhost/ut6/inicial/login.php
:: solucion: primero se pide el formulario para obtener la cookie UT6SOLSESS y el token
curl.exe -c anas.txt -b anas.txt http://localhost/ut6/solucion/login.php      (copiar el value del campo csrf → TOKEN)
curl.exe -c anas.txt -b anas.txt -d csrf=TOKEN -d email=ana@centro.es -d clave=Ana12345 http://localhost/ut6/solucion/login.php
```

Las salidas de abajo son las reales, obtenidas en local (PHP 8.2.12 y MariaDB 10.4.32, las versiones de XAMPP).

### Inyección en el filtro
Comando: `curl.exe -b ana.txt -G --data-urlencode "estado=x' OR '1'='1" http://localhost/ut6/inicial/devoluciones.php` (y lo mismo con `solucion/` y `anas.txt`)

Antes: Ana ve las devoluciones de **luis@centro.es** y ana@centro.es (el `OR '1'='1'` anula el filtro).
Después: HTTP 200, solo **ana@centro.es** y `Filtro: todos` (el valor no está en la lista blanca y se ignora).

Bloqueado en: `solucion/devoluciones.php` → `lista_blanca($_GET['estado'], ESTADOS_DEVOLUCION, '')` + `AND d.estado = ?`.

### Inyección en el orden
Comando (como admin): `curl.exe -b adm.txt -G --data-urlencode "orden=(CASE WHEN (SELECT SUBSTR(hash,1,1) FROM usuarios WHERE id=3)='e' THEN d.id ELSE -d.id END)" http://localhost/ut6/inicial/devoluciones.php`

Antes: con `'e'` el listado sale `1 2` y con `'x'` sale `2 1`: el orden **revela letra a letra el hash del admin** (inyección ciega).
Después: `2 1` en ambos casos (orden por defecto «más recientes»); la subconsulta nunca llega a MySQL.

Bloqueado en: `solucion/devoluciones.php` → `ORDENES_DEVOLUCION[$orden][1]` (solo claves `recientes`, `producto`, `estado`).

### XSS almacenado
Comando: entrar como admin y abrir `devoluciones.php` (o `curl.exe -b adm.txt http://localhost/ut6/inicial/devoluciones.php`)

Antes: `<td><script>alert(1)</script> La rueda no funciona</td>` → el navegador ejecuta el script con la sesión del admin.
Después: `<td>&lt;script&gt;alert(1)&lt;/script&gt; La rueda no funciona</td>` → se ve como texto. Además la respuesta lleva
`Content-Security-Policy: default-src 'self'; script-src 'none'; …`.

Bloqueado en: `e()` en todas las salidas de los cinco ficheros.

### IDOR
Comando: `curl.exe -b ana.txt http://localhost/ut6/inicial/devolucion_ver.php?id=1`

Antes: HTTP 200 con `Cliente: luis@centro.es` y su motivo.
Después: **HTTP 404** `No existe.` y en `data/seguridad.log`:
```
2026-12-11T11:10:14+01:00	idor_bloqueado	usuario=1	ip=::1	{"recurso":"devolucion","id":1,"propietario":2}
```
Ana sí ve la suya (`?id=2` → 200). Bloqueado en: `exigir_propietario()` de `seguridad.php`.

### CSRF
Comando: `curl.exe -b ana.txt http://localhost/ut6/inicial/devolucion_cancelar.php?id=1` (lo mismo que un `<img src="…">` en otra web)

Antes: HTTP 302 y la devolución 1 **(de Luis)** pasa a `cancelada`.
Después:

| Petición a `solucion/devolucion_cancelar.php` | Respuesta |
|---|---|
| `GET ?id=1` | **405** «Método no permitido: esta acción solo se acepta por POST.» (cabecera `Allow: POST`) |
| `curl.exe -b anas.txt -d id=2 …` (POST sin token) | **419** |
| `curl.exe -b anas.txt -d csrf=TOKEN -d id=1 …` (POST con token, pero es de Luis) | **404** + `idor_bloqueado` en el log |
| `curl.exe -b anas.txt -d csrf=TOKEN -d id=2 …` (la suya) | 302 y queda `cancelada` |
| Repetir la anterior | **409** (ya no está pendiente) |

### Validación
Comando: `curl.exe -b ana.txt -d linea=1003 -d cantidad=-3 -d motivo=x http://localhost/ut6/inicial/devolucion_nueva.php`

Antes: HTTP 200 y se inserta `3 | linea 1003 (de Luis) | usuario 1 | cantidad -3 | motivo x | pendiente`.
Después (`solucion/`, con `-d csrf=TOKEN`):

| Envío | Respuesta |
|---|---|
| `linea=1003` (es de Luis) | **404** «Esa línea de pedido no existe.» |
| `linea=1002 cantidad=-3 motivo=x` | **422** «Las unidades deben ser un número entero entre 1 y 1.» · «El motivo debe tener entre 10 y 300 caracteres.» |
| `linea=1002 cantidad=5` (compró 1) | **422** «Las unidades deben ser un número entero entre 1 y 1.» |
| Sin `csrf` | **419** |
| `linea=1002 cantidad=1 motivo=La pantalla parpadea` | 200 «Solicitud n.º 3 registrada.» |
| Otra pendiente de la línea 1001 (ya hay una) | **409** «Ya tienes una solicitud pendiente para este producto…» (UNIQUE de bd/04, error traducido) |

### Sin transacción
Comando (como admin): `curl.exe -b adm.txt -d id=2 -d decision=aprobada -d simular_fallo=1 http://localhost/ut6/inicial/devolucion_resolver.php`

| | stock teclado | cuenta tienda | cuenta Ana | devolución 2 | movimientos |
|---|---|---|---|---|---|
| Al empezar | 5 | 100000 | 10000 | pendiente | 0 |
| Antes (`inicial/`) | **6** | **97500** | 10000 | **aprobada** | 0 |
| Después (`solucion/`, con `-d csrf=TOKEN`) → **HTTP 500** | 5 | 100000 | 10000 | pendiente | 0 |

En `inicial/` desaparecen 25 € de la tienda que no llegan a Ana. En `solucion/` el `rollBack` del `catch` lo deshace todo;
el usuario ve «Se ha producido un error» y el detalle queda en el log:
```
2026-12-11T11:10:20+01:00	error_interno	usuario=3	ip=::1	{"tipo":"RuntimeException","mensaje":"Fallo simulado a mitad de operación","fichero":"devolucion_resolver.php","linea":62}
```

### Doble reembolso
Comando: el mismo POST sin `simular_fallo`, dos veces.

Antes: stock 7, tienda 95000, Ana 15000 y **2 movimientos**: Ana cobra dos veces la misma devolución.
Después: la 1.ª → 302; la 2.ª → **HTTP 409** «Esta devolución ya no está pendiente (estado: aprobada).»
Resultado: stock 6, tienda 97500, Ana 12500 y **1 movimiento** (`devolucion-2`).

### Otras comprobaciones
| Ataque | Respuesta en `solucion/` |
|---|---|
| `decision=cancelada` (o cualquier valor fuera de la lista) | **422** «Decisión no válida: debe ser aprobada o rechazada.» |
| Ana envía un POST a `devolucion_resolver.php` | **403** «Solo administración.» + `acceso_denegado_admin` en el log |
| `email=' OR '1'='1' -- -` en `solucion/login.php` | **401** «Email o clave incorrectos.» |
| Login correcto de Ana | su hash pasa de `d1659f8a…` (MD5) a `$argon2id$v=19$m=65536,t=4,p=1$…` |
| 6 intentos con clave mala para Luis | 401 ×5 y **429** el 6.º; con la clave buena sigue 429 hasta que pasan 15 min |

## Restricciones de la base de datos

`bd/04_restricciones_devoluciones.sql` (se importa con root después de 02 y 03) añade a `devoluciones`:

| Restricción | Qué impide | Qué ve el usuario |
|---|---|---|
| `chk_devoluciones_cantidad` · `CHECK (cantidad > 0)` | Devolver 0 o unidades negativas | 422 «Las unidades deben ser al menos 1.» |
| `chk_devoluciones_estado` · `CHECK (estado IN ('pendiente','aprobada','rechazada','cancelada'))` | Estados inventados (`decision=x`) | 422 «Estado de la devolución no permitido.» |
| `chk_devoluciones_motivo` · `CHECK (CHAR_LENGTH(motivo) BETWEEN 10 AND 300)` | Motivos vacíos o enormes | 422 «El motivo debe tener entre 10 y 300 caracteres.» |
| `uq_devoluciones_linea_pendiente` · columna generada `linea_pendiente = IF(estado='pendiente', linea_id, NULL)` + `UNIQUE` | Dos solicitudes pendientes de la misma línea (UNIQUE admite varios NULL, así que sí se puede volver a pedir tras cancelar o rechazar) | 409 «Ya tienes una solicitud pendiente para este producto. Espera a que se resuelva o cancélala.» |

La traducción la hace `traducir_error_bd()` en `seguridad.php`: busca el nombre de la restricción en el mensaje de
MariaDB/MySQL (SQLSTATE 23000), registra `restriccion_bd` en el log y devuelve código, campo y mensaje. El mensaje técnico
nunca se muestra. Además, `movimientos.referencia` ya era UNIQUE (bd/02): con la referencia fija `devolucion-<id>` la base de
datos tampoco admitiría un segundo reembolso.

## Lista de comprobación previa al despliegue
- [x] Depuración desactivada (`display_errors=0` en `seguridad.php`; los errores van a `data/seguridad.log`)
- [x] `.env` fuera del repositorio (`.gitignore`) y no accesible por URL (`solucion/.htaccess`)
- [x] Cabeceras de seguridad (CSP, `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`)
- [x] Usuario de la BD con permisos mínimos (`ut6_app`: SELECT, INSERT, UPDATE, DELETE), nunca root
- [x] `data/`, `bd/` y `herramientas/` con `.htaccess` que impide pedirlos por URL
- [ ] Cambiar la clave de `ut6_app` (la de `bd/01` es pública) y ponerla solo en `.env`
- [ ] HTTPS en el servidor: la cookie de sesión pasa a `Secure` automáticamente y conviene añadir `Strict-Transport-Security`
- [ ] Rotación y permisos de `data/seguridad.log`
- [ ] No desplegar nunca `inicial/` ni `herramientas/`

## Fuentes
- OWASP Top 10:2025: https://owasp.org/Top10/2025/
- OWASP SQL Injection Prevention Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/SQL_Injection_Prevention_Cheat_Sheet.html
- OWASP Query Parameterization Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Query_Parameterization_Cheat_Sheet.html
- OWASP Cross Site Scripting Prevention Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Cross_Site_Scripting_Prevention_Cheat_Sheet.html
- OWASP Content Security Policy Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Content_Security_Policy_Cheat_Sheet.html
- OWASP Input Validation Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Input_Validation_Cheat_Sheet.html
- OWASP Cross-Site Request Forgery Prevention Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Cross-Site_Request_Forgery_Prevention_Cheat_Sheet.html
- OWASP Authorization Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html
- OWASP Insecure Direct Object Reference Prevention Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Insecure_Direct_Object_Reference_Prevention_Cheat_Sheet.html
- OWASP Session Management Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html
- OWASP Password Storage Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Password_Storage_Cheat_Sheet.html
- OWASP Logging Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Logging_Cheat_Sheet.html
- Manual de PHP · PDO y sentencias preparadas: https://www.php.net/manual/es/pdo.prepared-statements.php
- Manual de PHP · Transacciones con PDO: https://www.php.net/manual/es/pdo.transactions.php
- Manual de PHP · Contraseñas (password_hash): https://www.php.net/manual/es/function.password-hash.php
- Manual de PHP · Seguridad de las sesiones: https://www.php.net/manual/es/session.security.php
- Manual de PHP · htmlspecialchars: https://www.php.net/manual/es/function.htmlspecialchars.php
- MariaDB · CONSTRAINT (CHECK): https://mariadb.com/kb/en/constraint/
- MariaDB · Columnas generadas: https://mariadb.com/kb/en/generated-columns/
- RFC 9110 (HTTP Semantics: 403, 404, 405, 409, 422): https://www.rfc-editor.org/rfc/rfc9110
