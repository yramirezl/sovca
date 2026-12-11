# Análisis productivo por fundo

El tablero muestra señales calculadas a partir de los registros del fundo activo. Un proceso diario envía al productor dueño un resumen solo cuando aparece una señal nueva. Los indicadores orientan una revisión; no diagnostican enfermedades ni demuestran por sí solos falta de alimento.

## Reglas actuales

| Área | Regla | Datos mínimos |
|---|---|---|
| Leche del fundo y por hembra | Compara el promedio diario del período seleccionado con el período anterior equivalente. Señala una caída de 20% o más e informa el promedio de hembras con registro y litros por hembra/día. En el análisis por hembra se descartan los días con más de 200 L y las hembras marcadas con aptitud Carne o Lana; las aptitudes Leche, Doble propósito o sin dato sí se revisan. | Al menos 5 fechas con registros en cada período. |
| Saltos de ordeño | Señala días sin registro entre dos fechas con producción de una misma hembra, dentro del período seleccionado. Es una señal de calidad de registro para el tablero; el correo no la envía para no llenar el mensaje con decenas de filas. | Al menos un día calendario sin registro. Indica una brecha de datos, no confirma que se haya omitido el ordeño. |
| Peso y crecimiento | Busca dos pesajes separados por 30 días o más; el más reciente debe estar dentro de los últimos 90 días. En animales de aptitud Carne de hasta 30 meses, Doble propósito o Lana de hasta 24 meses, avisa pérdida o estancamiento; una variación dentro de la tolerancia de 1-3 kg se informa como estancamiento, no como pérdida. En el resto avisa solo una pérdida significativa: 5% o más del peso anterior, o 10 kg o más. | Dos pesajes válidos; informa edad, aptitud y categoría del animal. También cuenta animales sin pesaje reciente. |
| Reproducción | En el correo revisa los últimos 12 meses de servicios y palpaciones. Señala hembras con 3 o más resultados Vacía (`medofisiologicos_id = 5`) sin gestación posterior, y cualquier aborto (`medofisiologicos_id = 4`), con prioridad alta si el aborto se repite. En el tablero usa el rango de fechas seleccionado. | Usa la fecha de palpación cuando existe y, como respaldo, la fecha del servicio. No infiere causas de infertilidad ni de aborto. |

La tendencia de peso no estima ganancia diaria esperada porque no hay metas parametrizadas por especie, edad y categoría. La señal recomienda revisar condición corporal, salud y alimentación con el contexto del animal.

## Correo de alertas

El proceso diario envía un solo correo por productor, con los fundos agrupados. Las señales se separan en **Producción de leche**, **Peso y crecimiento** y **Reproducción**, y se ordenan por prioridad. Los saltos de ordeño no se incluyen en el correo: son una señal de calidad de registro para el tablero y llenarían el mensaje con decenas de filas.

La leche compara el período reciente contra el anterior; el peso usa el último pesaje dentro de 90 días; la reproducción revisa 12 meses para detectar Vacías repetidas y abortos. La deduplicación evita repetir el mismo aviso: solo vuelve a notificar si cambia la severidad, aumenta el número de Vacías o aparece un nuevo aborto.

El proceso de correo llama al helper con `solo_alertas = true` e `incluir_brechas_leche = false`: así evita calcular series y eventos que no se usan en el mensaje y no consulta los saltos de ordeño.

## Lectura del tablero

El tablero prioriza las gráficas y muestra los hallazgos dentro de ellas; el detalle se abre debajo al seleccionar una barra o un punto. Solo crea gráficas cuando el fundo tiene movimientos para esa categoría:

- **Leche:** línea de litros del fundo con número de hembras registradas. Con rangos cortos usa el valor diario; con rangos largos muestra el promedio diario de cada mes.
- **Peso:** cantidad de animales con aumento, sin aumento o pérdida entre dos pesajes comparables (separados por 30 días o más) dentro del período.
- **Reproducción:** gráfica mensual con los resultados de servicios y los partos del período seleccionado; los pendientes se muestran aparte y no se cuentan como fallidos. Con uno o dos meses usa columnas agrupadas para comparar cada resultado; con más meses usa líneas y un eje propio para los partos, de modo que su volumen no aplaste las líneas de palpación. Los partos se cuentan por madre y fecha.

Debajo de **Actividad del Fundo**, la sección **Señales productivas** prioriza las gráficas: no hay tarjetas de ranking ni bloques separados de texto. Las notas de cobertura, vigencia de pesajes y comparación de leche van en el subtítulo de cada gráfica.

El productor ve primero las gráficas y, si quiere revisar un valor, selecciona una barra o un punto. El detalle aparece debajo de las gráficas con los animales, fechas, mediciones, estado y la recomendación correspondiente. Si no hay una selección, el detalle permanece oculto. **Actividad del Fundo** muestra además los partos y los litros producidos en el período, con un resumen de totales antes de la gráfica mensual.

Los tooltips describen cada serie y las leyendas son seleccionables. En reproducción, la leyenda abre los animales de ese resultado o los partos registrados, y cada barra o punto filtra por mes y tipo (incluidos **Vacía**, **Aborto** y **Parto**). En leche, la leyenda o un punto abre bajas y brechas individuales. El correo incluye la evidencia y la recomendación correspondiente.

En pantallas pequeñas el eje no repite fechas completas. Con rangos de hasta 45 días cada punto muestra solo el día y el mes/año va en el título de la gráfica; si el rango cruza de mes, el eje usa día/mes para evitar ambigüedad. Con rangos mayores, leche y peso se agrupan por mes como promedio diario y el título indica el año (o los años, si el rango cruza varios).

Cuando una gráfica tiene más de 8 categorías, se muestra una ventana con las más recientes (6 en teléfono, 9 en escritorio) y una barra de desplazamiento horizontal para recorrer el resto sin amontonar etiquetas. Las categorías se rotulan con día/mes o mes corto; el detalle completo sigue en el tooltip y en el título.

En **SOVCA Offline**, Inicio presenta un resumen local de leche, pesajes y servicios. Lee ventanas por índices de fecha (30 días de leche, hasta 12 meses de servicios y un año de pesajes), con un máximo de filas por consulta; los gráficos usan Canvas sin animación ni dependencias. Si se alcanza el tope, la tarjeta indica que la muestra es parcial. Las categorías sin movimientos no generan una gráfica.

## Archivos

- `lib/analisis_productivo_helper.php`: cálculo compartido por la API del tablero y el proceso de correo.
- `data_json/data_dashboard_analisis_productivo.php` y `views/dashboard/dashboard.php`: carga y presentación de señales.
- `alertas/controlador_analisis_productivo.php`: análisis diario, deduplicación y envío al productor dueño.
- `alertas/enviar_analisis_productivo.php`: construcción y envío del correo.
- `scripts/migracion_analisis_productivo.sql`: tabla de control de señales notificadas.
- `scripts/cron/analisis_productivo.sh`: wrapper del proceso y su log.

## Puesta en marcha

1. Desplegar el código por el canal habitual del repositorio.
2. Aplicar `scripts/migracion_analisis_productivo.sql` en la base de datos de la instalación.
3. Probar desde el clon local con `scripts/cron/analisis_productivo.sh --dry-run`; para revisar el cuerpo del primer correo, añadir `--html`.
4. Instalar el wrapper en `/opt/backups/script/sovca/` siguiendo el procedimiento de `scripts/cron/README.md` y programarlo diariamente a las 06:30:

```cron
30 6 * * * /opt/backups/script/sovca/analisis_productivo.sh
```

El proceso solo corre por CLI. Si no existe la tabla de estado, termina con error explícito y no envía correos. La deduplicación es por fundo y señal: guarda el aviso únicamente después de un envío exitoso y elimina su estado cuando la señal deja de aparecer. Si vuelve a presentarse más adelante, se notificará de nuevo. También avisa cambios materiales: la caída de leche cruza una banda de severidad, aumenta o cambia la fecha de una Vacía, aparece un nuevo aborto o la pérdida de peso cruza una banda de severidad; no reenvía por variaciones diarias menores.
