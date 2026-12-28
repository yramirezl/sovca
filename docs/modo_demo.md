# Modo demostración (acceso con base de datos de pruebas)

El sistema puede ofrecerse en modo demostrativo: un visitante entra al login,
pulsa **Acceso demostrativo**, se crea su propia cuenta y empieza a trabajar
inmediatamente en una **base de datos aparte** (`sovca_demo`) que tiene la misma
estructura que la base real y solo los **catálogos básicos** cargados.

- **Verificación del correo obligatoria**: la cuenta se crea recién cuando el
  visitante escribe el código de 6 dígitos que recibe por correo.
- Vigencia de la cuenta: **15 días** (configurable).
- Rol: **PRODUCTOR (2)**, con su propio fundo de prueba creado automáticamente.
- Cada usuario demo trabaja en **su propio fundo**: los datos no se mezclan
  entre demos y los datos reales de producción nunca se copian ni se tocan.
- Muchos usuarios demo pueden estar conectados al mismo tiempo.

---

## 1. Cómo está armado

| Pieza | Archivo | Para qué |
|---|---|---|
| Configuración | `config/demo.php` | Nombre de la base, credenciales, días de vigencia, plan, límites. |
| Lógica | `lib/demo_helper.php` | Conexión PDO a la base demo, solicitud + verificación del correo, alta de cuenta, autenticación, sesión, purga. |
| Pantalla | `views/demo/index.php` | Formulario público + paso de verificación con código de 6 dígitos. |
| Endpoint | `controllers/demo_controller.php` | `crear_cuenta`, `verificar_codigo`, `reenviar_codigo`, `estado`, `salir`. |
| Instalador | `scripts/demo_instalar.php` | Crea la base, copia estructura y catálogos, ajusta secuencias. |
| Botón | `views/login.php` | Enlace “Acceso demostrativo” + aviso de cuenta vencida. |
| Login | `controllers/musuarios_controller.php` | Respaldo: si el usuario no existe en la base real, se busca en la demo. |

### El aislamiento de la base

`config/conexion.php` decide la cadena de conexión de php-activerecord así:

```
sesión normal  → pgsql://…/sovca_qas
sesión demo    → pgsql://…/sovca_demo      ($_SESSION['demo'] === 1)
```

Como todos los modelos usan la conexión por defecto, **no hay que cambiar
ningún módulo**: listados, formularios, reportes y vistas funcionan igual, solo
que contra la base de pruebas.

---

## 2. Puesta en marcha

```bash
# 1) Crear la base de pruebas (estructura + catálogos)
php scripts/demo_instalar.php

# 2) Verificar en config/demo.php
#    SOVCA_DEMO_ACTIVO = true
```

Requisitos:

- `pg_dump` y `psql` en el `PATH` (paquete `postgresql-client`).
- Las credenciales de instalación (`SOVCA_DEMO_ADMIN_USUARIO` /
  `SOVCA_DEMO_ADMIN_CLAVE`, por defecto las de ejecución) deben poder **crear
  bases de datos**. La sesión demo, en cambio, usa el rol de la aplicación
  (`SOVCA_DB_USER`, o sea `sovca_app`), que solo lee y escribe.
- `pg_dump` debe ser de la misma versión o superior al servidor.
- **Correo saliente configurado** (`config/mail.php` o variable `SOVCA_SMTP_PASS`):
  el alta demo exige verificar el correo. Sin SMTP nadie puede crear una
  cuenta demo (el instalador lo avisa al terminar).

Opciones del instalador:

| Opción | Efecto |
|---|---|
| `--recrear` | Borra la base destino y la vuelve a crear desde cero (útil para “resetear” la demo). |
| `--purgar` | Desactiva las cuentas demo vencidas y sus fundos (no borra filas). |
| `--sin-catalogos` | Solo estructura, sin datos de catálogo. |
| `--origen=` / `--destino=` | Cambiar las bases (por defecto `sovca_qas` → `sovca_demo`). |

### Qué se copia

- **Estructura completa**: tablas, vistas, secuencias, índices y restricciones.
- **Catálogos globales**: `mroles`, `mtipousuarios`, `mtipofundos`,
  `mtipoganaderias`, `mtipoganados`, `mtiposervicios`, `mtipomensajes`,
  `mplanes`, `msuscripciones`, `maptitudes`, `mestadofisiologicos`,
  `mestatusganados`, `mestatusanimales`, `mcausadescartes`,
  `mcausamortalidades`, `mcategoriaganados`, `mpaises`, `mestados`,
  `mmunicipios`, `mparroquias`, `mmensajes`, `mdetamensajes`,
  `mpromomensajes`.
- **Catálogos mixtos** (solo las filas globales, `mfundos_id = 0`):
  `mcategorias`, `mcategoriaproductos`, `mconsecutivopesos`, `mperiodos`,
  `mpresentaciones`, `mproductos`, `mrazas`, `mmetaservicios`.

Todo lo operativo (animales, lotes, servicios, nacimientos, controles,
desincorporaciones, usuarios y fundos reales) queda **vacío**.

Además, el instalador (y cada petición, de forma idempotente) crea las dos
tablas propias del modo demo:

| Tabla | Para qué |
|---|---|
| `demo_verificaciones` | Solicitudes pendientes: datos de la cuenta, tipo de ganadería elegido, hash del código, expiración, intentos y último envío. |
| `demo_registros` | Bitácora de cuentas creadas: usuario, fundo, tipo de ganadería, correo, IP, vencimiento y `email_verificado`. |

---

## 3. Varios usuarios demo a la vez

El diseño soporta **muchas cuentas demo simultáneas**:

- Cada usuario tiene su **propia sesión** y su **propio fundo**; todas las
  consultas del sistema ya filtran por `mfundos_id`, así que dos demos nunca
  se ven los datos entre sí.
- La solicitud y la creación de la cuenta van en **transacciones cortas**; los
  duplicados concurrentes de usuario/correo los resuelve la base (índice único
  `uq_musuarios_username_activo`) y el sistema responde con un mensaje claro.
- La creación de las tablas de apoyo ignora los errores de "ya existe": dos
  peticiones simultáneas no rompen el registro.
- El límite por IP (`SOVCA_DEMO_MAX_POR_IP`, por defecto **20 por día**) está
  pensado para no bloquear a varias personas de una misma oficina que comparten
  salida a Internet. Si se espera un uso masivo desde una sola IP, se sube o se
  pone en `0`.
- Recomendaciones de infraestructura: `max_connections` de PostgreSQL por
  encima del número de usuarios previsto y `pm.max_children` de PHP-FPM acorde.

---

## 4. Qué se copia

---

## 5. Flujo del visitante

1. Login → botón **Acceso demostrativo** (`views/login.php`).
2. Pantalla `views/demo/index.php`, paso 1:
   - nombre, correo, usuario, contraseña (con la misma política del sistema),
   - nombre del fundo (opcional; por defecto `Fundo Demo <USUARIO>`),
   - **tipo de ganadería** (ovina o caprina): define el tipo del fundo y la
     sesión, así que todas las pruebas usan las categorías, razas y períodos
     de la ganadería elegida,
   - captcha (el mismo del login) y aceptación de condiciones.
3. `demo_controller.php` → `bovs_demo_solicitar_cuenta()`:
   - valida duplicados de usuario/correo y el límite por IP,
   - guarda la solicitud en `demo_verificaciones`,
   - envía un **código de 6 dígitos** al correo (15 minutos, un solo uso).
   **Todavía no existe usuario ni fundo.**
4. Paso 2 en la misma pantalla: el visitante escribe el código.
   `bovs_demo_confirmar_cuenta()` comprueba el código (máx. 5 intentos) y,
   solo si es correcto:
   - crea `musuarios` (rol 2, correo ya verificado),
   - crea `mfundos` + `mfundosxusuarios` + `mplanesxfundo` (hoy → +15 días),
   - registra la cuenta en `demo_registros` con `email_verificado = true`,
   - deja la sesión iniciada con `$_SESSION['demo'] = 1`.
5. Entra directo al panel de inicio con sus menús de productor.

Botones del paso 2: **Reenviar código** (con espera mínima de 60 s) y
**Cambiar mis datos** (vuelve al formulario y pide un captcha nuevo).

### Volver a entrar (segunda visita)

La pantalla `views/demo/index.php` tiene **dos pestañas**:

| Pestaña | Qué hace |
|---|---|
| **Crear cuenta** | El registro completo con verificación de correo (pasos 1 y 2). |
| **Ya tengo cuenta** | Formulario de ingreso para una cuenta demo existente: usuario, contraseña y captcha propio. |

- El ingreso llama a `demo_controller.php → action=login`, que reutiliza
  `bovs_demo_autenticar()` (mismo hash y mismas validaciones que el login del
  sistema) y deja la sesión con `$_SESSION['demo'] = 1`.
- Tiene su **propio espacio de captcha** (`captcha_demo_login`) para que
  "Cambiar" en un formulario no invalide el del otro
  (`controllers/mcaptcha_controller.php` acepta ese slot por GET **o** por
  POST: la pantalla lo manda en el cuerpo del POST).
- El login del sistema tiene **un solo** acceso al módulo
  (**Acceso demostrativo** → `demo/`): las dos opciones viven aquí adentro, no
  en el login. `views/demo/?ingresar=1` sigue abriendo la pestaña de ingreso si
  se llega con ese parámetro.
- Si la cuenta venció, el mensaje lo dice y ofrece crear una nueva.

> **Ojo con la sesión demo.** Mientras `$_SESSION['demo'] = 1`,
> `config/conexion.php` conecta contra `sovca_demo`. Por eso `views/login.php`
> **limpia la marca demo al cargarse**: si no, un login con una cuenta real
> hecho desde el mismo navegador consultaba la base de pruebas y respondía
> "Usuario o contraseña incorrecta" sin motivo.

Cuando se cumple la vigencia, el login responde `?stat=demo_vencida` con un
aviso que ofrece crear otra cuenta.

### Por qué se verifica el correo

- Evita cuentas anónimas y basura en la base de pruebas.
- Cada demo queda asociada a una persona identificable, así los datos que
  cargue **sirven como datos reales** para evaluar el sistema.
- Es la barrera anti-abuso de fondo (el límite por IP es solo una ayuda).

---

## 6. Configuración (`config/demo.php`)

| Constante | Por defecto | Descripción |
|---|---|---|
| `SOVCA_DEMO_ACTIVO` | `true` | Muestra el botón y habilita las sesiones demo. |
| `SOVCA_DEMO_DB` | `sovca_demo` | Base de pruebas. |
| `SOVCA_DEMO_DB_ORIGEN` | `sovca_qas` | Base que se clona (solo estructura + catálogos). |
| `SOVCA_DEMO_HOST` / `_PUERTO` / `_USUARIO` / `_CLAVE` | `127.0.0.1` / `5432` / `postgres` / `postgres` | Conexión. |
| `SOVCA_DEMO_DIAS` | `15` | Vigencia de la cuenta. |
| `SOVCA_DEMO_PLAN_ID` | `5` (DIAMANTE) | Plan del fundo demo. |
| `SOVCA_DEMO_MAX_POR_IP` | `20` | Cuentas por IP cada 24 h (0 = sin límite). |
| `SOVCA_DEMO_VERIF_MINUTOS` | `15` | Vigencia del código de verificación. |
| `SOVCA_DEMO_VERIF_INTENTOS` | `5` | Intentos por código antes de anularlo. |
| `SOVCA_DEMO_REENVIO_SEG` | `60` | Espera mínima para reenviar el código. |
| `SOVCA_DEMO_PAIS` | `Venezuela` | País del fundo demo. |

Para **apagar** la demostración: `SOVCA_DEMO_ACTIVO = false`. El botón
desaparece del login y las sesiones marcadas como demo vuelven a resolver
contra la base real, así que conviene además cerrar esas sesiones.

---

## 7. Mantenimiento

```bash
# Desactivar cuentas vencidas (recomendado: cron diario)
php scripts/demo_instalar.php --purgar

# Resetear por completo la demo (borra cuentas y datos de prueba)
php scripts/demo_instalar.php --recrear
```

Cron sugerido:

```cron
0 4 * * *  cd /var/www/html/sovca && php scripts/demo_instalar.php --purgar >> /var/log/sovca_demo.log 2>&1
```

### Mantener el esquema al día (obligatorio tras cada mejora)

La demo se creó **una sola vez** clonando el esquema de la base real. Cada vez
que una mejora toca la base (vistas corregidas, columnas nuevas, funciones,
índices, restricciones o disparadores), la demo se queda con la versión vieja y
sus pantallas fallan o muestran datos incompletos. Para eso está:

```bash
# 1) ¿qué le falta a la demo? (no cambia nada)
php scripts/demo_actualizar_esquema.php

# 2) aplicarlo
php scripts/demo_actualizar_esquema.php --aplicar

# 3) si la mejora trae su propio archivo de migración, se aplica igual en la demo
php scripts/demo_actualizar_esquema.php --aplicar --sql=scripts/migracion_lo_que_sea.sql
```

Qué hace:

- compara `SOVCA_DB_NAME` (base real) contra `sovca_demo` objeto por objeto;
- **solo agrega y reemplaza definiciones**: secuencias, tablas y columnas que
  falten, `CREATE OR REPLACE` de funciones y vistas, índices, restricciones y
  disparadores;
- recrea automáticamente las vistas dependientes que se pierdan al rehacer una
  vista base (una vista no guarda datos, así que no hay riesgo);
- **no toca los datos** de la demo (cuentas y fundos demo siguen intactos);
- omite tablas de respaldo/trabajo (`_bkp_*`, `_tmp_*`, `*_backup`);
- avisa (no ejecuta) de columnas o vistas que existen en la demo y no en el
  origen; para quitarlas hay que pedir `--prune`.

Flujo recomendado en cada despliegue:

```bash
# base real
psql -U postgres -d bovs_server -f scripts/migracion_nueva.sql

# demo (esquema + la misma migración)
php scripts/demo_actualizar_esquema.php --aplicar --sql=scripts/migracion_nueva.sql
```

El script es idempotente: correrlo dos veces seguidas no cambia nada la segunda
vez. Si algo falla, lista cada objeto con su error y termina con código 1.

### La demo no se puede actualizar: «must be owner» / «permission denied for schema public»

Síntoma: `demo_actualizar_esquema.php --aplicar` termina con 0 cambios y una
lista de errores como

```
x manimales_fundo_lote_activos_idx: ... ERROR: must be owner of table manimales
x vmregnacimientos: ... ERROR: must be owner of view vmregnacimientos
x vmregnacimientos_v1: ... ERROR: permission denied for schema public
```

Causa: la demo se instaló cuando `SOVCA_DB_USER` era `postgres`, así que sus
tablas, vistas y secuencias pertenecen a `postgres`; el sincronizador conecta
con el usuario de la aplicación (`sovca_app`) y no puede modificarlas. Además,
en PostgreSQL 15+ el esquema `public` solo da `CREATE` al dueño de la base.

`REASSIGN OWNED BY postgres TO sovca_app` **no sirve**:

```
ERROR: cannot reassign ownership of objects owned by role postgres
       because they are required by the database system
```

Solución: `scripts/demo_reasignar_duenio.sql` cambia el dueño objeto por
objeto (también el de la base, que es lo que habilita `CREATE` en `public`).
Se pasa por `<` porque los archivos del repositorio quedan `640 root:www-data`:

```bash
cd /var/www/html/sovca
sudo -u postgres psql -d sovca_demo -v duenio=sovca_app \
     < scripts/demo_reasignar_duenio.sql

sudo php scripts/demo_actualizar_esquema.php --aplicar
```

Es idempotente y no toca los datos de la demo. Las secuencias ligadas a una
columna (`SERIAL`/`IDENTITY`) se dejan como están: siguen a su tabla.

En una instalación nueva el problema no aparece si `demo_instalar.php` se
ejecuta con el mismo `SOVCA_DB_USER` que usa la aplicación.

---

## 8. Seguridad y límites

- **Separación total**: los datos reales no se copian; un error en la demo no
  puede modificar producción.
- **Correo verificado**: sin confirmar el código no se crea la cuenta, así que
  no entran registros anónimos y los datos cargados son de alguien
  identificable (sirven como datos reales).
- **Código de un solo uso**: 6 dígitos, 15 minutos, máximo 5 intentos,
  reenvío con espera de 60 s; se guarda solo el `sha256` del código.
- **Límite por IP**: `SOVCA_DEMO_MAX_POR_IP` cuentas cada 24 horas
  (bitácora en la tabla `demo_registros` de la base demo).
- **Contraseñas**: misma política y misma firma (`md5(sal + clave)`) que el
  resto del sistema.
- **Captcha** obligatorio en el paso 1, igual que en el login.
- **Sin módulos de administración**: la cuenta demo es PRODUCTOR (rol 2), así
  que no ve pantallas de administración ni el modo soporte.
- **Vigencia**: se controla en dos puntos: el login (aviso `demo_vencida`) y el
  vencimiento de suscripción que ya aplica `config/conexion.php`.
- La base demo debe tener su propio respaldo si se quiere conservar; el
  instalador con `--recrear` la borra sin preguntar.

---

## 10. Comprar la suscripción y conservar los datos

El usuario demo **siempre** ve el botón **Comprar suscripción** en la barra
superior (verde, con el icono de WhatsApp). Abre el mismo número del botón
“¡Mejora tu Plan Ahora!” pero con un mensaje que ya lleva **su usuario demo y
su fundo**, para que el administrador sepa qué cuenta importar.

```mermaid
flowchart LR
    A[Usuario demo] -->|Comprar suscripción| B[WhatsApp del administrador]
    B --> C[Administrador: Usuarios → Importar cuenta demo]
    C --> D[1. Elige la demo]
    D --> E[2. Crea la cuenta oficial<br/>plan + suscripción]
    E --> F[3. Marca los procesos<br/>y los importa]
    F --> G[Cuenta demo cerrada<br/>datos en la cuenta oficial]
```

### El mismo correo no vuelve a servir para otra demo

Cuando una cuenta demo vence, se cierra o se migra, su **correo queda
bloqueado** para nuevas demostraciones. El intento de registro responde:

> “Ese correo ya usó la cuenta de demostración. Para conservar tus datos y
> seguir trabajando, compra tu suscripción: *escríbenos por WhatsApp*.”

Si la cuenta ya fue migrada, el mensaje invita a iniciar sesión con la cuenta
definitiva.

### Módulo del administrador

Ruta: **Usuarios del sistema → “Usuarios Demo”** (roles 1 y 4). El botón antes
se llamaba “Importar cuenta demo”; ahora abre el listado de usuarios demo y la
acción de importar vive en cada fila.

| Paso | Qué hace |
|---|---|
| 1 · Usuarios demo | Lista las cuentas demo con su fundo, vencimiento, estado y **qué procesos cargó** (con cantidades). Por defecto muestra solo las **activas**; el interruptor **Activos / Todos** permite ver vencidas, inactivas e importadas. También permite recuperar una cuenta cerrada que conserve datos y no tenga una migración oficial completa. |
| 2 · Cuenta oficial | Crea el usuario productor, su fundo, el plan y la suscripción comprada (misma política de contraseña del sistema), o recupera esa cuenta si una importación anterior quedó pendiente. |
| 3 · Importar datos | Muestra los procesos con su cantidad; se marcan los que se quieren conservar y se copian. |

Las cuentas nuevas de demostración y las cuentas oficiales creadas al migrarlas
usan el rol **PRODUCTOR** y el tipo **USUARIO**, resueltos desde los catálogos
activos de cada base. Si falta alguno o está duplicado, la creación se detiene
con un error en lugar de guardar un tipo sin asignar. Al recuperar una cuenta
oficial importada en un intento anterior, también se verifica y corrige el tipo
USUARIO si había quedado vacío.

Si el administrador decide **no importar** nada, con el botón de la papelera
(cerrar) o “Terminar sin importar” la cuenta demo queda cerrada igual.

### Cómo se copian los datos

- Se copian **fila por fila** entre `sovca_demo` y la base real (mismo servidor,
  misma estructura).
- `id` = id demo + **offset** de esa tabla en el destino → no choca con las
  filas de otros fundos.
- `mfundos_id` → el fundo oficial recién creado.
- Claves de catálogos propios del fundo (lote, potrero, raza, categoría,
  producto, presentación, período, control, movimiento…) se **remapean** con el
  offset de la tabla referenciada.
- `codigo_rgb_id_animal` se **renumera** con el estándar del fundo oficial
  (`SOVCA-0<fundo>-0<n>`, en sucesión desde 01: los animales activos primero y
  los dados de baja después). El mapa código demo → código nuevo se aplica
  también a las referencias por código en servicios, nacimientos, leches,
  pesos, controles, desincorporaciones y movimientos de rebaño; el contador
  `manimalxfundos_contador` queda por encima del último código reasignado.
- `uuid_local` se **regenera** (tiene índice único) y `user_create`/
  `user_modify` pasan al usuario oficial.
- Antes de copiar se valida que el usuario y el fundo destino estén vinculados,
  que las tablas seleccionadas estén vacías para ese fundo y que no haya
  códigos de ternero repetidos. Si una clave única choca, se revierte toda la
  importación: no se omiten filas ni se deja una copia parcial.
- Al terminar se **ajustan las secuencias** para que la app siga insertando.
- Todo va en **una transacción**: si algo falla, no queda nada a medias.

**Procesos disponibles**: categorías, razas, lotes, potreros, productos y
presentaciones, períodos y metas, ficha de animales, servicios, nacimientos,
producción de leche, consecutivo de pesos, control sanitario, control sanitario
por lote, desincorporaciones y movimiento de rebaño.

Cada grupo declara sus **dependencias**: al marcar “Consecutivo de pesos” se
importan también los animales (y sus catálogos) para que los datos tengan
sentido. Esas dependencias se agregan solas.

**Caso especial**: `mregnacimientos.codigo_ternero` es único en toda la base.
Si el código de un ternero del demo ya existe en la cuenta oficial, se cancela
la importación completa y no se modifica ningún registro del fundo destino.

### Cerrar la demo al importar

Al importar, la cuenta demo queda:

- `demo_registros.migrado = true`, con `migrado_a_usuario` y `migrado_fundo_id`;
- `cerrada = true` y el usuario demo `status = 0`.

Así no se puede volver a usar ni sirve para pedir otra demostración.

---

## 11. Archivos tocados

```
config/demo.php                      (nuevo)
config/conexion.php                  (elige la base según la sesión)
lib/demo_helper.php                  (nuevo)
lib/demo_import_helper.php           (nuevo · importación a cuenta oficial)
controllers/demo_controller.php      (nuevo)
controllers/demo_import_controller.php (nuevo · módulo del administrador)
controllers/musuarios_controller.php (respaldo de login demo)
views/demo/index.php                 (nuevo)
views/usuarios/importar_demo.php     (nuevo · pantalla del administrador)
views/mensajesdemo/index.php         (nuevo · correos demo para invitarlos a comprar)
lib/mensajes_demo_helper.php         (nuevo · listado y envío a usuarios demo)
lib/demo_correos_auto_helper.php     (nuevo · secuencia automática de correos)
scripts/demo_correos_auto.php        (nuevo · cron de la secuencia)
views/usuarios/index.php             (botón “Importar cuenta demo”)
views/login.php                      (botón + aviso de vencimiento)
views/layouts/barra_navegacion_superior.php (botón “Comprar suscripción”)
scripts/demo_instalar.php            (nuevo)
docs/modo_demo.md                    (este documento)
```
