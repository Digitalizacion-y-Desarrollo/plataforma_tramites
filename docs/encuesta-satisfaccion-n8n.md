# Propuesta: encuesta de satisfacción con n8n

## Objetivo y alcance

Enviar por correo una invitación a evaluar la experiencia de realizar un trámite en el portal. n8n consultará periódicamente la base de datos y enviará un enlace a la encuesta pública del portal.

El portal incluye una página pública de encuesta y recepción de respuestas mediante invitaciones individuales. El envío de correos y la creación de invitaciones desde n8n aún deben configurarse.

## Integración con solicitudes

La tabla `solicitudes` guarda el folio, el correo de contacto, el trámite y el estado actual. El estado se relaciona mediante `solicitud_estado_id` con el catálogo `solicitud_estados`.

Para una primera etapa se propone invitar a las solicitudes con estado **`APROBADA`**. `RECHAZADA` también es un estado final, pero incluirlo requiere una decisión explícita y adaptar las preguntas al resultado.

La migración `2026_12_14_000001_add_encuesta_to_solicitudes_table.php` agrega a `solicitudes` el campo booleano `encuesta`, con valor predeterminado `false`. Debe aplicarse antes de activar el flujo. En MySQL se consultará como `0` o `1`:

- `0`: no se ha registrado el envío de la invitación.
- `1`: n8n registró que el proveedor aceptó el envío.

Este campo **no indica que la persona respondió**, ni garantiza la entrega del correo. Tampoco identifica intentos o errores. El significado propuesto debe mantenerse consistente entre el portal y n8n.

## Flujo propuesto en n8n

1. Sustituir el disparador manual por **Schedule Trigger**, por ejemplo, cada cinco minutos.
2. Consultar con el nodo MySQL las solicitudes aprobadas y pendientes de invitación.
3. Para cada resultado, preparar el correo y el enlace de la encuesta.
4. Enviar el correo mediante el proveedor configurado.
5. Solo si el proveedor acepta el envío, actualizar `encuesta` a `1` para el `id` de esa solicitud.
6. Registrar y revisar los errores; una solicitud cuyo correo falle debe permanecer pendiente.

La consulta puede reemplazar los nodos «Finalizo?» y «Consultar tramite» del flujo actual:

```sql
SELECT
    s.id,
    s.folio,
    s.email_contacto,
    s.nombres_solicitante,
    s.departamento_nombre_snapshot,
    t.nombre AS tramite
FROM solicitudes AS s
INNER JOIN solicitud_estados AS e
    ON e.id = s.solicitud_estado_id
INNER JOIN tramites AS t
    ON t.id = s.tramite_id
WHERE e.clave = 'APROBADA'
  AND s.encuesta = 0
ORDER BY s.fecha_terminacion, s.id;
```

Consultar por la clave `APROBADA`, no por un ID fijo: el ID puede variar entre ambientes. Si se utiliza **Loop Over Items**, conectar el último nodo del procesamiento de cada elemento de vuelta al nodo del bucle; verificar también sus salidas de iteración y finalización en la versión instalada de n8n.

Después del envío, actualizar únicamente la solicitud procesada mediante un parámetro:

```sql
UPDATE solicitudes
SET encuesta = 1
WHERE id = ?
  AND encuesta = 0;
```

Configurar el parámetro con el `id` de la solicitud original según las opciones del nodo MySQL de la versión instalada de n8n; no concatenar valores en el SQL. Una actualización de cero filas significa que la solicitud ya no estaba pendiente o no se encontró, por lo que debe revisarse.

### Activación y limitaciones

- La primera consulta incluirá **todas las solicitudes aprobadas anteriores** con `encuesta = 0`. Si solo deben incluirse solicitudes nuevas, acordar una fecha de corte y filtrar por `fecha_terminacion`.
- Impedir ejecuciones simultáneas del workflow reduce duplicados, pero no garantiza un envío único. Si el proveedor acepta el correo y después falla la actualización, la siguiente ejecución puede reenviarlo. El campo booleano no permite resolver por sí solo ese caso ni asegurar entrega exactamente una vez; si se necesita esa garantía, se deberá diseñar un mecanismo adicional de seguimiento e idempotencia.
- Conceder a n8n una cuenta de base de datos con acceso limitado a las tablas y operaciones necesarias. Proteger credenciales, respaldos e historial de ejecuciones; evitar conservar datos personales más tiempo del necesario.
- No incluir CURP, correo u otros datos personales en la URL. Si se requiere asociar una respuesta con una solicitud o impedir respuestas duplicadas, definir un enlace con token aleatorio, expiración y validación del lado del servidor. Un folio o UUID por sí solos no deben tratarse como credenciales.
- Definir si las respuestas serán anónimas o vinculadas a solicitudes. Informarlo a la ciudadanía; no prometer anonimato si es posible identificar a la persona.
- Confirmar la política de privacidad y el tratamiento de respuestas antes de habilitar el envío.

## Correo sugerido

**Asunto:** Cuéntanos tu experiencia con el trámite {{ tramite }}

**Contenido:**

> Hola, {{ nombre }}:
>
> Tu trámite {{ tramite }}, con folio {{ folio }}, ha concluido. Te invitamos a responder una breve encuesta para ayudarnos a mejorar la atención.
>
> Responder es voluntario y toma aproximadamente 2 minutos.
>
> Responder encuesta: {{ enlace }}
>
> Municipio de Nezahualcóyotl

El tiempo estimado y el texto de privacidad deben ajustarse tras probar el formulario y definir la plataforma. El correo no debe solicitar contraseñas ni pagos.

## Formulario general propuesto

**Título:** Encuesta de satisfacción del Portal de Trámites

**Introducción:** Queremos conocer tu experiencia para mejorar nuestros servicios. La encuesta es voluntaria. [Agregar aquí el aviso de privacidad aplicable y explicar si las respuestas se vinculan con la solicitud].

Usar una escala uniforme de **1 a 5**: 1 = muy insatisfecho/a, 2 = insatisfecho/a, 3 = neutral, 4 = satisfecho/a y 5 = muy satisfecho/a. Incluir **«No aplica»** cuando corresponda. No solicitar nuevamente CURP, correo ni otros datos personales.

| Pregunta | Tipo | Obligatoria |
| --- | --- | --- |
| En general, ¿qué tan satisfecho/a estás con la experiencia de realizar tu trámite? | Escala 1–5 | Sí |
| ¿Qué tan claras fueron las instrucciones y los requisitos? | Escala 1–5 | Sí |
| ¿Qué tan sencillo fue completar y enviar la solicitud? | Escala 1–5 | Sí |
| ¿Qué tan satisfecho/a estás con el tiempo de atención? | Escala 1–5 o no aplica | Sí |
| ¿Qué tan clara fue la información recibida sobre el avance de tu solicitud? | Escala 1–5 o no aplica | Sí |
| ¿Tuviste algún problema durante el trámite? | Sí / No | Sí |
| ¿Qué podríamos mejorar? | Texto libre | No |

**Mensaje final:** Gracias por compartir tu experiencia. Tus comentarios nos ayudan a mejorar.

## Preguntas dinámicas sugeridas

Mostrar estas preguntas solo cuando corresponda, a partir de información confiable de la solicitud o de una respuesta anterior. Si la plataforma elegida no admite condiciones, dejarlas fuera o incluir «No aplica». Estas son propuestas, no reglas implementadas.

| Condición | Pregunta | Respuesta sugerida |
| --- | --- | --- |
| Contestó que tuvo un problema | ¿En qué parte del proceso tuviste el principal problema? | Requisitos / Llenado / Carga de documentos / Pago / Seguimiento / Otro |
| Seleccionó «Otro» | ¿Qué problema tuviste? | Texto libre opcional |
| Hubo carga de documentos | ¿Qué tan sencillo fue cargar los documentos solicitados? | Escala 1–5 o no aplica |
| Hubo una solicitud de corrección | ¿Qué tan claras fueron las indicaciones para corregir tu solicitud? | Escala 1–5 o no aplica |
| El trámite requirió pago | ¿Qué tan claras fueron las instrucciones de pago? | Escala 1–5 o no aplica |
| La persona recibió atención de un servidor público | ¿Qué tan satisfecho/a estás con la atención recibida? | Escala 1–5 o no aplica |
| Se incluye en el futuro una solicitud rechazada | ¿Qué tan clara fue la explicación del resultado de tu solicitud? | Escala 1–5 o no aplica |

Evitar formular preguntas basadas en supuestos: por ejemplo, no mostrar la de atención personal únicamente porque exista un departamento asociado. Antes de incorporar preguntas específicas por tipo de trámite, acordar qué información se desea medir y revisar que sea aplicable a ese trámite.

## Almacenamiento propuesto para respuestas

La migración `2026_12_14_000002_create_encuesta_respuestas_tables.php` crea dos tablas:

- `encuestas_respondidas`: identifica cada respuesta completa y la vincula con una solicitud mediante `solicitud_id`. Sus fechas permiten agrupar por periodo.
- `encuesta_respuestas`: guarda una fila por pregunta, con una clave estable, el texto de la pregunta al contestarla y columnas separadas para valor numérico, opción y texto libre. La combinación de encuesta y clave de pregunta es única.

Para obtener estadísticas comparables, quien registre las respuestas debe mantener estable el significado de cada `pregunta_clave` y de las opciones; si cambia sustancialmente una pregunta o escala, debe asignarse una clave nueva. Por ejemplo, una calificación puede guardarse como `pregunta_clave = SATISFACCION_GENERAL` y `valor_numerico = 5`; «No aplica» puede guardarse en `valor_opcion` como `NO_APLICA`, sin registrar una calificación numérica. No confundir un valor vacío con cero.

El controlador valida las respuestas y las guarda en una transacción. Serializa las respuestas sobre la solicitud para aceptar una sola encuesta por solicitud, incluso con varias invitaciones. La base de datos por sí sola no impide la inserción directa de encuestas duplicadas; n8n no debe insertar respuestas.

Estas respuestas **no son anónimas**, ya que se relacionan con la solicitud. El campo `solicitudes.encuesta` sigue indicando el envío de la invitación, no la recepción de una respuesta.

## Enlace único para n8n

Aplicar primero las migraciones de `encuesta`, respuestas e invitaciones. La tabla `encuesta_invitaciones` guarda el hash SHA-256 del token, la solicitud, la caducidad y la fecha de respuesta; nunca debe guardar el token original.

Para cada correo, n8n debe generar **32 bytes criptográficamente aleatorios**, codificarlos como 64 caracteres hexadecimales minúsculos, calcular el SHA-256 del texto hexadecimal y registrar una invitación con UUID, `solicitud_id`, `token_hash`, `expira_at`, `created_at` y `updated_at`. Definir la vigencia antes de activar el flujo; no existe una duración predeterminada. La URL es `https://DOMINIO_DEL_PORTAL/encuestas/TOKEN`, donde `TOKEN` es el texto original de 64 caracteres, no el hash. Usar HTTPS y proteger los datos de ejecución de n8n, pues el token permite responder.

Crear la invitación antes de enviar el correo y marcar `solicitudes.encuesta = 1` solo después de que el proveedor acepte el envío. Si el envío falla, gestionar la invitación pendiente y el reintento sin registrar el token en texto plano en MySQL. El booleano de envío y el token no resuelven por sí solos fallos parciales ni duplicados de correo. Las invitaciones caducadas o utilizadas no permiten responder; se necesita una invitación nueva para reemplazar una caducada, siempre que todavía no exista respuesta.

Las preguntas generales se validan en el servidor. Las preguntas sobre pago y correcciones aparecen cuando la solicitud indica un flujo de pago o tiene correcciones registradas; las preguntas sobre carga de documentos y atención personal aún no se muestran porque no se ha definido una señal inequívoca para determinar su aplicación.

## Decisiones pendientes

- ¿La invitación se enviará solo para `APROBADA` o también para `RECHAZADA`?
- ¿Se incluirán solicitudes históricas o se definirá una fecha de corte?
- ¿Cuál será la vigencia de las invitaciones y cómo se realizará su reposición?
- ¿Quién revisará los resultados y cómo se atenderán los errores o posibles duplicados de envío?
