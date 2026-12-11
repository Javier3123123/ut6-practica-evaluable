# dwes-ut6 · Javier San Juan

## Práctica evaluable «Securiza tu CRUD» · cómo arrancarla

1. Copia el repositorio en `C:\xampp\htdocs\ut6` y arranca **Apache** y **MySQL** en XAMPP.
2. phpMyAdmin (usuario root) → pestaña SQL → `bd/01_crear_base_de_datos.sql`. Después, con la base `ut6_seguridad`
   elegida → Importar, **en este orden**: `bd/02_tablas_y_datos.sql`, `bd/03_practica_devoluciones.sql` y
   `bd/04_restricciones_devoluciones.sql`. Para volver al principio: 02, 03 y 04 otra vez.
3. Copia `solucion/.env.example` como `solucion/.env` y pon en `DB_PASS` la clave de `ut6_app` (la de `bd/01`).
4. Versión segura: `http://localhost/ut6/solucion/login.php` → entra como Ana, Luis o admin → `devoluciones.php`.
   Versión vulnerable (para atacar): `http://localhost/ut6/inicial/login.php` → `http://localhost/ut6/inicial/devoluciones.php`.
   El login seguro migra la clave a Argon2id: si después `inicial/login.php` no te deja entrar, importa 02, 03 y 04.
5. Registro de seguridad: `data/seguridad.log` (no se sube a Git).

| Requisito | Qué se ha hecho | Ficheros |
|---|---|---|
| Base | Funciones comunes, sesión segura, cabeceras, `.env`, login Argon2id con límite de intentos (E7/E8) | `solucion/seguridad.php`, `solucion/login.php`, `solucion/logout.php` |
| 1. Consultas | Todas preparadas; filtro por estado con parámetro y orden con lista blanca | `solucion/devoluciones.php`, `devolucion_cancelar.php`, `devolucion_resolver.php` |
| 2. Entrada y salida | Línea del cliente (404), unidades y motivo (422 por campo), decisión en lista blanca; todo con `e()` | `solucion/devolucion_nueva.php` y el resto |
| 3. CSRF y sesión | Token en todo POST (419); cancelar solo por POST (405) | todos los formularios, `seguridad.php` |
| 4. Integridad | Aprobar en una transacción con `rollBack`; 409 si ya no está pendiente; restricciones con error traducido | `solucion/devolucion_resolver.php`, `bd/04_restricciones_devoluciones.sql` |
| 5. Acceso | Propietario en ver y cancelar (404 + log); rol de la BD para resolver (403) | `solucion/devolucion_ver.php`, `devolucion_cancelar.php`, `seguridad.php` |
| 6. Documentación | Modelo de amenazas, evidencias antes/después y fuentes | `SEGURIDAD.md` |

---

# Laboratorio UT6 · Seguridad e integridad de la información (0613 DWES)

Mini-aplicación PHP 8.2+ con MySQL/MariaDB (XAMPP) y **vulnerabilidades a propósito** (`inicial/`) y su versión
corregida (`solucion/`). Solo para uso en local. **No la publiques nunca en un servidor accesible.**

## Puesta en marcha con XAMPP
1. Copia esta carpeta en `C:\xampp\htdocs\ut6` y arranca **Apache** y **MySQL** en el panel de XAMPP.
2. **Crea la base de datos (una vez):** `http://localhost/phpmyadmin` → pestaña **SQL** → pega `bd/01_crear_base_de_datos.sql` → **Continuar**.
   Crea la base `ut6_seguridad` (utf8mb4) y el usuario `ut6_app` con permisos mínimos.
3. **Tablas y datos:** elige `ut6_seguridad` en el panel izquierdo → **Importar** → `bd/02_tablas_y_datos.sql`.
   Vuelve a importarlo cuando quieras dejar los datos como al principio (después de cada ataque).
4. En `solucion/`, copia `.env.example` como `.env`.
5. Versión vulnerable: `http://localhost/ut6/inicial/login.php` · versión corregida: `http://localhost/ut6/solucion/login.php`.

Por consola (opcional): `C:\xampp\mysql\bin\mysql -u root < bd\01_crear_base_de_datos.sql` y
`C:\xampp\mysql\bin\mysql -u root ut6_seguridad < bd\02_tablas_y_datos.sql`.

Si aparece «could not find driver», activa `extension=pdo_mysql` en `C:\xampp\php\php.ini` y reinicia Apache.
En la consola de Windows usa `curl.exe` (en PowerShell, `curl` a secas es otro comando).

Usuarios de prueba: `ana@centro.es / Ana12345`, `luis@centro.es / Luis12345`, `admin@centro.es / Admin12345`.
(Las claves están en MD5 para el ejercicio 7: la solución las migra a Argon2id al iniciar sesión.)

Los `.htaccess` de `data/`, `facturas/`, `adjuntos/`, `bd/`, `herramientas/` y `solucion/` (ficheros ocultos como `.env`)
impiden pedirlos por URL: solo los lee PHP.

## Panel de demostraciones (profesorado)
`http://localhost/ut6/panel/` lanza cada ataque contra `inicial/` y `solucion/` con un clic y muestra en directo saldos, stock,
usuarios (tipo de hash), comentarios y las últimas líneas de `data/seguridad.log`. Necesita `solucion/.env`.
Las páginas de ataque CSRF están en `herramientas/` (se abren con doble clic, mejor en Firefox).

## Ataques de demostración (contra `inicial/`)
En MySQL, el comentario `--` necesita un espacio detrás: por eso los ataques terminan en `-- -`.

| Ejercicio | Ataque | Comando |
|---|---|---|
| E1 SQLi | Entrar sin clave | `curl.exe -X POST --data-urlencode "email=' OR '1'='1' -- -" -d clave=x http://localhost/ut6/inicial/login.php` |
| E2 XSS | Script almacenado | Publica `<script>alert(1)</script>` en comentarios.php (con sesión iniciada) |
| E3 Validación | Rol admin desde fuera | `curl.exe -X POST -d email=yo@x.es -d clave=12345678 -d rol=admin http://localhost/ut6/inicial/registro.php` |
| E5 Travesía | Leer un fichero ajeno | `curl.exe "http://localhost/ut6/inicial/descarga.php?f=../data/secreto.txt"` |
| E6 Transacción | Dinero que desaparece | `curl.exe -X POST -d origen=1 -d destino=2 -d importe=1000 -d simular_fallo=1 http://localhost/ut6/inicial/transferencia.php` |
| E6 Concurrencia | Vender 3 con stock 1 | `php herramientas/carrera.php http://localhost/ut6/inicial/comprar.php 3 id=2` |
| E8 IDOR | Factura de otro | Inicia sesión como Ana y abre `factura.php?id=2` |

Repite los mismos ataques contra `solucion/` y comprueba que se bloquean (403, 404, 419, 422, 429…).

## Ficheros
- `bd/01_crear_base_de_datos.sql` · base de datos utf8mb4 y usuario `ut6_app` con permisos mínimos.
- `bd/02_tablas_y_datos.sql` · tablas InnoDB con restricciones (UNIQUE, CHECK, FOREIGN KEY), dinero en céntimos, y datos de prueba.
- `herramientas/carrera.php` · lanza peticiones simultáneas para la demo de concurrencia.
- `inicial/` · código de partida del alumnado.
- `solucion/` · solucionario del profesorado (`seguridad.php` reúne las funciones reutilizables).

## Ejercicios espejo (alumnado)

Cada demostración de la profesora (E1–E9) tiene un ejercicio espejo (E1b–E9b) con el mismo fallo en otro fichero de `inicial/`:

| Espejo | Fichero | Ataque | Respuesta en `solucion/` |
|---|---|---|---|
| E1b · E2b | `buscar.php` | `q=x' UNION SELECT CONCAT(email, ' · ', hash), 0 FROM usuarios -- -` · `q=<script>alert(1)</script>` | Sin resultados · `&lt;script&gt;` |
| E3b | `alta_producto.php` | `nombre=` `precio=-5` `stock=99999` | 422 con error por campo |
| E4b | `cambiar_email.php` | POST sin token desde otra web | 419 |
| E5b | `usuarios.php` · `adjunto.php` | `orden=(SELECT …)` · `f=../data/secreto.txt` | Orden por defecto / 403 · 404 |
| E6b | `pedido.php` | 5 unidades con stock 1 · `simular_fallo=1` | 409 · 500 sin cambios |
| E7b | `cambiar_clave.php` | Clave nueva «a»; hash SHA-1 | 422 · hash `$argon2id$` |
| E8b | `movimientos.php` | Luis pide `cuenta=1` | 404 + línea en el log |
| E9b | `contacto.php` | `mensaje=x` muestra la clave SMTP | Mensaje genérico; detalle en el log sin la clave |

Las tablas `pedidos` y `lineas_pedido` están en `bd/02_tablas_y_datos.sql`; los adjuntos de prueba, en `adjuntos/`.
