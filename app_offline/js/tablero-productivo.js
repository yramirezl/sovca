// Resumen productivo offline. Lee ventanas acotadas de IndexedDB y dibuja
// Canvas estáticos, sin bibliotecas ni animaciones para cuidar el móvil.
(function (global) {
    'use strict';

    const LIMITE_LECTURA = 4000;
    const DIAS_LECHE = 30;
    const DIAS_PESO = 365;
    const DIAS_PESO_VIGENTE = 90;
    const COLORES = {
        leche: '#168A57', promedio: '#34495E',
        aumento: '#168A57', estancado: '#D48A18', perdida: '#C94545',
        gestacion: '#168A57', vacia: '#C94545', aborto: '#D48A18', seguimiento: '#2786A6',
    };

    function diaISO(fecha) {
        return fecha.getFullYear() + '-' + String(fecha.getMonth() + 1).padStart(2, '0')
            + '-' + String(fecha.getDate()).padStart(2, '0');
    }

    function desplazarDia(fecha, dias) {
        const resultado = new Date(fecha.getFullYear(), fecha.getMonth(), fecha.getDate());
        resultado.setDate(resultado.getDate() + dias);
        return resultado;
    }

    function moverMes(fecha, meses) {
        return new Date(fecha.getFullYear(), fecha.getMonth() + meses, 1);
    }

    function numero(valor) {
        const resultado = Number(valor);
        return Number.isFinite(resultado) ? resultado : 0;
    }

    function registroActivo(registro) {
        return Number(registro && registro.status != null ? registro.status : 1) === 1;
    }

    function diaRegistro(valor) {
        const dia = String(valor || '').slice(0, 10);
        return /^\d{4}-\d{2}-\d{2}$/.test(dia) ? dia : '';
    }

    function leerVentana(almacen, indice, desde, hasta, limite) {
        return Db.obtenerVentanaReciente(almacen, indice, desde, hasta, limite || LIMITE_LECTURA);
    }

    async function analizar() {
        const hoy = new Date();
        const hoyISO = diaISO(hoy);
        const ayer = diaISO(desplazarDia(hoy, -1));
        const lecheDesde = diaISO(desplazarDia(hoy, -DIAS_LECHE));
        const leche = await leerVentana('produccion_leche', 'fecha_produccion', lecheDesde, ayer);
        const registrosLeche = leche.registros.filter((fila) => registroActivo(fila) && diaRegistro(fila.fecha_produccion));
        const porDia = new Map();
        const porAnimal = new Map();

        registrosLeche.forEach((fila) => {
            const fecha = diaRegistro(fila.fecha_produccion);
            const codigo = String(fila.codigo_rgb_id_animal_hembra || '');
            if (!codigo) return;
            const litros = numero(fila.cantidad_leche_m) + numero(fila.cantidad_leche_t);
            if (!porDia.has(fecha)) porDia.set(fecha, { fecha, litros: 0, animales: new Set() });
            const dia = porDia.get(fecha);
            dia.litros += litros;
            dia.animales.add(codigo);
            if (!porAnimal.has(codigo)) porAnimal.set(codigo, new Map());
            const diasAnimal = porAnimal.get(codigo);
            diasAnimal.set(fecha, (diasAnimal.get(fecha) || 0) + litros);
        });

        const lecheSerie = Array.from(porDia.values()).sort((a, b) => a.fecha.localeCompare(b.fecha))
            .map((dia) => ({
                fecha: dia.fecha,
                fechaCorta: dia.fecha.slice(5).replace('-', '/'),
                litros: dia.litros,
                animales: dia.animales.size,
            }));

        const actuales = [], anteriores = [];
        porDia.forEach((dia) => {
            if (dia.fecha >= diaISO(desplazarDia(hoy, -7)) && dia.fecha <= ayer) actuales.push(dia);
            if (dia.fecha >= diaISO(desplazarDia(hoy, -14)) && dia.fecha <= diaISO(desplazarDia(hoy, -8))) anteriores.push(dia);
        });
        const promedioActual = actuales.length ? actuales.reduce((suma, dia) => suma + dia.litros, 0) / actuales.length : 0;
        const promedioAnterior = anteriores.length ? anteriores.reduce((suma, dia) => suma + dia.litros, 0) / anteriores.length : 0;
        const hembrasActuales = actuales.length ? actuales.reduce((suma, dia) => suma + dia.animales.size, 0) / actuales.length : 0;
        const hembrasAnteriores = anteriores.length ? anteriores.reduce((suma, dia) => suma + dia.animales.size, 0) / anteriores.length : 0;
        const lecheSuficiente = actuales.length >= 5 && anteriores.length >= 5;
        const caidaLeche = lecheSuficiente && promedioAnterior > 0
            ? ((promedioAnterior - promedioActual) / promedioAnterior) * 100 : 0;

        const alertasLecheAnimal = [];
        porAnimal.forEach((dias, codigo) => {
            const actual = [], anterior = [];
            dias.forEach((litros, fecha) => {
                if (fecha >= diaISO(desplazarDia(hoy, -7)) && fecha <= ayer) actual.push(litros);
                if (fecha >= diaISO(desplazarDia(hoy, -14)) && fecha <= diaISO(desplazarDia(hoy, -8))) anterior.push(litros);
            });
            if (actual.length < 5 || anterior.length < 5) return;
            const mediaActual = actual.reduce((a, b) => a + b, 0) / actual.length;
            const mediaAnterior = anterior.reduce((a, b) => a + b, 0) / anterior.length;
            const caida = mediaAnterior > 0 ? ((mediaAnterior - mediaActual) / mediaAnterior) * 100 : 0;
            if (caida >= 20) alertasLecheAnimal.push({ codigo, caida, mediaActual, mediaAnterior });
        });
        alertasLecheAnimal.sort((a, b) => b.caida - a.caida);

        const huecosPorAnimal = new Map();
        porAnimal.forEach((dias, codigo) => {
            const fechas = Array.from(dias.keys()).sort();
            let totalSaltos = 0, diasSinRegistro = 0, mayorSalto = 0, tramoReciente = null;
            for (let i = 1; i < fechas.length; i++) {
                const anterior = Date.parse(fechas[i - 1] + 'T00:00:00Z');
                const actual = Date.parse(fechas[i] + 'T00:00:00Z');
                const faltan = Math.round((actual - anterior) / 86400000) - 1;
                if (faltan <= 0) continue;
                totalSaltos++;
                diasSinRegistro += faltan;
                mayorSalto = Math.max(mayorSalto, faltan);
                tramoReciente = { desde: fechas[i - 1], hasta: fechas[i] };
            }
            if (totalSaltos) huecosPorAnimal.set(codigo, { codigo, totalSaltos, diasSinRegistro, mayorSalto, tramoReciente });
        });
        const brechasLeche = Array.from(huecosPorAnimal.values())
            .sort((a, b) => b.mayorSalto - a.mayorSalto || b.diasSinRegistro - a.diasSinRegistro);

        const pesos = await leerVentana('pesos', 'fecha_pesaje', diaISO(desplazarDia(hoy, -DIAS_PESO)), ayer);
        const pesosPorAnimal = new Map();
        pesos.registros.filter((fila) => registroActivo(fila) && diaRegistro(fila.fecha_pesaje)).forEach((fila) => {
            const codigo = String(fila.codigo_rgb_id_animal || '');
            if (!codigo) return;
            if (!pesosPorAnimal.has(codigo)) pesosPorAnimal.set(codigo, []);
            pesosPorAnimal.get(codigo).push({ fecha: diaRegistro(fila.fecha_pesaje), peso: numero(fila.peso) });
        });
        const conteoPeso = { aumento: 0, sinAumento: 0, perdida: 0 };
        const detallesPeso = [];
        let comparacionesPeso = 0, pesajesVencidos = 0;
        pesosPorAnimal.forEach((filas, codigo) => {
            filas.sort((a, b) => b.fecha.localeCompare(a.fecha));
            const actual = filas[0];
            if (!actual) return;
            const edadActual = Math.floor((Date.parse(hoyISO + 'T00:00:00Z') - Date.parse(actual.fecha + 'T00:00:00Z')) / 86400000);
            if (edadActual > 90) {
                pesajesVencidos++;
                return;
            }
            const umbralAnterior = Date.parse(actual.fecha + 'T00:00:00Z') - 30 * 86400000;
            const anterior = filas.find((fila) => Date.parse(fila.fecha + 'T00:00:00Z') <= umbralAnterior);
            if (!anterior) return;
            comparacionesPeso++;
            const diferencia = actual.peso - anterior.peso;
            if (diferencia > 0) conteoPeso.aumento++;
            else if (diferencia < 0) {
                conteoPeso.perdida++;
                detallesPeso.push({ codigo, actual: actual.peso, anterior: anterior.peso, diferencia, fechaActual: actual.fecha, fechaAnterior: anterior.fecha });
            } else {
                conteoPeso.sinAumento++;
                detallesPeso.push({ codigo, actual: actual.peso, anterior: anterior.peso, diferencia, fechaActual: actual.fecha, fechaAnterior: anterior.fecha });
            }
        });

        const desdeServicios = diaISO(desplazarDia(hoy, -365));
        const [serviciosFecha, serviciosPalpacion] = await Promise.all([
            leerVentana('servicios', 'f_servicio', desdeServicios, hoyISO, 2500),
            leerVentana('servicios', 'f_palpacion', desdeServicios, hoyISO, 2500),
        ]);
        const serviciosUnicos = new Map();
        serviciosFecha.registros.concat(serviciosPalpacion.registros).forEach((fila) => {
            const id = fila.uuid_local || fila.codigo_servicio
                || [fila.codigo_rgb_id_animal_hembra, fila.f_servicio, fila.nro_servicio].join('|');
            serviciosUnicos.set(id, fila);
        });
        const eventos = [];
        serviciosUnicos.forEach((fila) => {
            if (!registroActivo(fila)) return;
            const fecha = diaRegistro(fila.f_palpacion) || diaRegistro(fila.f_servicio);
            if (!fecha || fecha < desdeServicios || fecha > hoyISO) return;
            const estado = Number(fila.medofisiologicos_id || 0);
            const tipo = estado === 1 ? 'gestacion' : (estado === 4 ? 'aborto' : (estado === 5 ? 'vacia' : 'seguimiento'));
            eventos.push({ codigo: String(fila.codigo_rgb_id_animal_hembra || ''), fecha, tipo, numero: Number(fila.nro_servicio || 0) });
        });
        const meses = [];
        for (let offset = -11; offset <= 0; offset++) {
            const mes = moverMes(hoy, offset);
            const clave = diaISO(mes).slice(0, 7);
            meses.push({ mes: clave, etiqueta: String(mes.getMonth() + 1).padStart(2, '0'), gestacion: 0, vacia: 0, aborto: 0, seguimiento: 0 });
        }
        const porMes = new Map(meses.map((mes) => [mes.mes, mes]));
        const vaciasPorAnimal = new Map(), abortosPorAnimal = new Map(), ultimoAbortoPorAnimal = new Map();
        eventos.forEach((evento) => {
            const mes = porMes.get(evento.fecha.slice(0, 7));
            if (mes) mes[evento.tipo]++;
            if (evento.tipo === 'vacia' && evento.codigo) vaciasPorAnimal.set(evento.codigo, (vaciasPorAnimal.get(evento.codigo) || 0) + 1);
            if (evento.tipo === 'aborto' && evento.codigo) {
                abortosPorAnimal.set(evento.codigo, (abortosPorAnimal.get(evento.codigo) || 0) + 1);
                ultimoAbortoPorAnimal.set(evento.codigo, evento.fecha);
            }
        });
        const repetidasVacias = Array.from(vaciasPorAnimal.values()).filter((total) => total >= 3).length;
        const abortosRepetidos = Array.from(abortosPorAnimal.values()).filter((total) => total > 1).length;
        const listaVacias = Array.from(vaciasPorAnimal.entries()).filter(([, total]) => total >= 3)
            .map(([codigo, total]) => ({ codigo, total })).sort((a, b) => b.total - a.total).slice(0, 8);
        const listaAbortos = Array.from(abortosPorAnimal.entries())
            .map(([codigo, total]) => ({ codigo, total, fecha: ultimoAbortoPorAnimal.get(codigo) || '' }))
            .sort((a, b) => b.total - a.total || b.fecha.localeCompare(a.fecha)).slice(0, 8);

        return {
            leche: { serie: lecheSerie, actual: promedioActual, anterior: promedioAnterior, hembrasActuales, hembrasAnteriores, diasActuales: actuales.length, diasAnteriores: anteriores.length, suficiente: lecheSuficiente, caida: caidaLeche, alertas: alertasLecheAnimal, brechas: brechasLeche, truncado: leche.truncado },
            peso: { conteo: conteoPeso, detalles: detallesPeso.sort((a, b) => a.diferencia - b.diferencia).slice(0, 8), comparaciones: comparacionesPeso, vencidos: pesajesVencidos, truncado: pesos.truncado },
            reproduccion: { meses, eventos, repetidasVacias, abortosRepetidos, listaVacias, listaAbortos, truncado: serviciosFecha.truncado || serviciosPalpacion.truncado },
        };
    }

    function agregar(tag, clase, texto, padre) {
        const nodo = document.createElement(tag);
        if (clase) nodo.className = clase;
        if (texto != null) nodo.textContent = texto;
        padre.appendChild(nodo);
        return nodo;
    }

    function crearCanvas(padre, etiqueta) {
        const canvas = document.createElement('canvas');
        canvas.className = 'inicio-productivo__grafica';
        canvas.setAttribute('role', 'img');
        canvas.setAttribute('aria-label', etiqueta);
        canvas.style.width = '100%';
        canvas.style.height = '128px';
        canvas.height = 128;
        canvas.width = 360;
        padre.appendChild(canvas);
        return canvas;
    }

    function prepararCanvas(canvas) {
        const ancho = Math.max(260, Math.floor(canvas.clientWidth || 320));
        const alto = 128;
        const escala = Math.min(1.5, global.devicePixelRatio || 1);
        canvas.width = Math.floor(ancho * escala);
        canvas.height = Math.floor(alto * escala);
        const contexto = canvas.getContext('2d');
        contexto.setTransform(escala, 0, 0, escala, 0, 0);
        contexto.clearRect(0, 0, ancho, alto);
        contexto.font = '11px system-ui, sans-serif';
        contexto.lineWidth = 1;
        return { contexto, ancho, alto };
    }

    function dibujarLinea(canvas, serie, promedio) {
        const { contexto: ctx, ancho, alto } = prepararCanvas(canvas);
        const izq = 34, der = 8, arriba = 8, abajo = 22;
        const anchoPlot = ancho - izq - der, altoPlot = alto - arriba - abajo;
        const maximo = Math.max(1, ...serie.map((punto) => punto.litros), promedio || 0) * 1.12;
        ctx.strokeStyle = '#d9d4c8';
        ctx.fillStyle = '#6b6455';
        for (let linea = 0; linea < 3; linea++) {
            const y = arriba + altoPlot * linea / 2;
            ctx.beginPath(); ctx.moveTo(izq, y); ctx.lineTo(ancho - der, y); ctx.stroke();
            ctx.fillText(Math.round(maximo * (1 - linea / 2)).toString(), 2, y + 4);
        }
        const x = (indice) => izq + (serie.length <= 1 ? anchoPlot / 2 : indice * anchoPlot / (serie.length - 1));
        const y = (valor) => arriba + altoPlot * (1 - valor / maximo);
        if (promedio > 0) {
            ctx.save(); ctx.setLineDash([5, 4]); ctx.strokeStyle = COLORES.promedio;
            ctx.beginPath(); ctx.moveTo(izq, y(promedio)); ctx.lineTo(ancho - der, y(promedio)); ctx.stroke(); ctx.restore();
        }
        ctx.strokeStyle = COLORES.leche; ctx.lineWidth = 2;
        ctx.beginPath();
        serie.forEach((punto, indice) => indice ? ctx.lineTo(x(indice), y(punto.litros)) : ctx.moveTo(x(indice), y(punto.litros)));
        ctx.stroke();
        ctx.fillStyle = COLORES.leche;
        serie.forEach((punto, indice) => { ctx.beginPath(); ctx.arc(x(indice), y(punto.litros), 2.5, 0, Math.PI * 2); ctx.fill(); });
        ctx.fillStyle = '#6b6455';
        if (serie.length) {
            ctx.fillText(serie[0].fechaCorta, izq, alto - 4);
            ctx.fillText(serie[serie.length - 1].fechaCorta, Math.max(izq, ancho - 42), alto - 4);
        }
    }

    function dibujarBarras(canvas, filas, series) {
        const { contexto: ctx, ancho, alto } = prepararCanvas(canvas);
        const izq = 12, der = 8, arriba = 10, abajo = filas.length > 1 ? 22 : 8;
        const anchoPlot = ancho - izq - der, altoPlot = alto - arriba - abajo;
        const maximo = Math.max(1, ...filas.map((fila) => series.reduce((suma, serie) => suma + fila[serie.campo], 0)));
        const espacio = anchoPlot / Math.max(1, filas.length);
        const barra = Math.max(3, Math.min(12, espacio * 0.62));
        filas.forEach((fila, indice) => {
            let yBase = arriba + altoPlot;
            const x = izq + indice * espacio + (espacio - barra) / 2;
            series.forEach((serie) => {
                const valor = numero(fila[serie.campo]);
                const altoBarra = altoPlot * valor / maximo;
                yBase -= altoBarra;
                ctx.fillStyle = serie.color;
                ctx.fillRect(x, yBase, barra, altoBarra);
            });
            if (fila.mes && indice % 2 === 0) {
                ctx.fillStyle = '#6b6455';
                ctx.font = '9px system-ui, sans-serif';
                ctx.fillText(fila.etiqueta || fila.mes.slice(5), x - 5, alto - 3);
            }
        });
        ctx.strokeStyle = '#d9d4c8'; ctx.beginPath(); ctx.moveTo(izq, arriba + altoPlot); ctx.lineTo(ancho - der, arriba + altoPlot); ctx.stroke();
    }

    function dibujarBarrasHorizontales(canvas, filas) {
        const { contexto: ctx, ancho } = prepararCanvas(canvas);
        const margenIzquierdo = 98;
        const anchoBarra = Math.max(50, ancho - margenIzquierdo - 28);
        const maximo = Math.max(1, ...filas.map((fila) => fila.valor));
        filas.forEach((fila, indice) => {
            const y = 12 + indice * 36;
            ctx.fillStyle = '#5d5547';
            ctx.font = '10px system-ui, sans-serif';
            ctx.fillText(fila.etiqueta, 2, y + 13);
            ctx.fillStyle = '#e8e0cd';
            ctx.fillRect(margenIzquierdo, y, anchoBarra, 18);
            ctx.fillStyle = fila.color;
            ctx.fillRect(margenIzquierdo, y, anchoBarra * fila.valor / maximo, 18);
            ctx.fillStyle = '#201d18';
            ctx.fillText(String(fila.valor), margenIzquierdo + anchoBarra + 5, y + 13);
        });
    }

    function crearCard(panel, titulo, resumen, recomendacion, etiquetaCanvas) {
        const card = agregar('article', 'inicio-productivo__tarjeta', null, panel);
        agregar('h3', 'inicio-productivo__titulo', titulo, card);
        agregar('p', 'inicio-productivo__resumen', resumen, card);
        const canvas = crearCanvas(card, etiquetaCanvas);
        agregar('p', 'inicio-productivo__recomendacion', recomendacion, card);
        return { card, canvas };
    }

    function leyenda(padre, items) {
        const contenedor = agregar('div', 'inicio-productivo__leyenda', null, padre);
        items.forEach((item) => {
            const linea = agregar('span', 'inicio-productivo__leyenda-item', null, contenedor);
            const muestra = agregar('span', 'inicio-productivo__muestra', null, linea);
            muestra.style.backgroundColor = item.color;
            agregar('span', '', item.nombre, linea);
        });
    }

    function fechaCorta(fecha) {
        return fecha ? fecha.slice(8, 10) + '/' + fecha.slice(5, 7) : '';
    }

    async function insertar(contenedor) {
        let datos;
        try {
            datos = await analizar();
        } catch (error) {
            console.warn('No se pudo calcular el resumen productivo offline:', error);
            return;
        }

        const tieneLeche = datos.leche.serie.length > 0;
        const tienePeso = datos.peso.comparaciones > 0;
        const tieneReproduccion = datos.reproduccion.eventos.length > 0;
        if (!tieneLeche && !tienePeso && !tieneReproduccion) return;

        const panel = agregar('section', 'inicio-seccion inicio-productivo', null, contenedor);
        agregar('p', 'inicio-seccion__titulo', 'Resumen productivo', panel);
        agregar('p', 'inicio-productivo__nota', 'Indicadores recientes para orientar la revisión en campo.', panel);
        const tarjetas = agregar('div', 'inicio-productivo__tarjetas', null, panel);

        if (tieneLeche) {
            let resumen = datos.leche.suficiente
                ? 'Promedio diario: ' + datos.leche.actual.toFixed(1) + ' L; período anterior: ' + datos.leche.anterior.toFixed(1) + ' L.'
                : 'Registros insuficientes para comparar dos períodos (mínimo 5 días por período).';
            resumen += ' Hembras registradas/día: ' + datos.leche.hembrasActuales.toFixed(1) + '.';
            let recomendacion = datos.leche.caida >= 20
                ? 'Baja de ' + datos.leche.caida.toFixed(1) + '%. Confirma los ordeños y cuántas hembras se registraron antes de atribuir una causa.'
                : 'Revisa los saltos de registro antes de interpretar una variación de producción.';
            if (datos.leche.truncado) resumen += ' Muestra parcial por volumen de datos.';
            const card = crearCard(tarjetas, 'Leche', resumen, recomendacion, 'Litros registrados por día y promedio diario del período');
            if (datos.leche.serie.length) dibujarLinea(card.canvas, datos.leche.serie, datos.leche.actual);
            leyenda(card.card, [
                { nombre: 'Litros por día', color: COLORES.leche },
                { nombre: 'Promedio últimos 7 días', color: COLORES.promedio },
            ]);
            if (datos.leche.alertas.length || datos.leche.brechas.length) {
                const detalle = agregar('details', 'inicio-productivo__detalle', null, card.card);
                agregar('summary', '', 'Revisar ' + (datos.leche.alertas.length + datos.leche.brechas.length) + ' señales', detalle);
                const lista = agregar('ul', '', null, detalle);
                datos.leche.alertas.slice(0, 8).forEach((item) => agregar('li', '', item.codigo + ': baja ' + item.caida.toFixed(1) + '%', lista));
                datos.leche.brechas.slice(0, 8).forEach((item) => agregar('li', '', item.codigo + ': ' + item.totalSaltos + ' saltos; mayor ' + item.mayorSalto + ' día(s), hasta ' + fechaCorta(item.tramoReciente.hasta), lista));
            }
        }

        if (tienePeso) {
            const c = datos.peso.conteo;
            const resumen = datos.peso.comparaciones + ' animales comparables; '
                + c.perdida + ' con pérdida, ' + c.sinAumento + ' sin aumento y ' + c.aumento + ' con aumento.'
                + (datos.peso.vencidos ? ' ' + datos.peso.vencidos + ' con pesajes de más de 90 días (lectura del último año).' : '')
                + (datos.peso.truncado ? ' Muestra parcial por volumen de datos.' : '');
            const recomendacion = c.perdida
                ? 'Prioriza confirmar la medición y revisar condición, salud y alimentación; un pesaje aislado no identifica la causa.'
                : 'Programa el próximo pesaje para confirmar la evolución.';
            const card = crearCard(tarjetas, 'Peso', resumen, recomendacion, 'Animales con aumento, sin aumento o pérdida de peso');
            dibujarBarrasHorizontales(card.canvas, [
                { etiqueta: 'Pérdida', valor: c.perdida, color: COLORES.perdida },
                { etiqueta: 'Sin aumento', valor: c.sinAumento, color: COLORES.estancado },
                { etiqueta: 'Aumento', valor: c.aumento, color: COLORES.aumento },
            ]);
            leyenda(card.card, [
                { nombre: 'Aumento', color: COLORES.aumento },
                { nombre: 'Sin aumento', color: COLORES.estancado },
                { nombre: 'Pérdida', color: COLORES.perdida },
            ]);
            if (datos.peso.detalles.length) {
                const detalle = agregar('details', 'inicio-productivo__detalle', null, card.card);
                agregar('summary', '', 'Ver animales sin aumento o con pérdida', detalle);
                const lista = agregar('ul', '', null, detalle);
                datos.peso.detalles.forEach((item) => agregar('li', '', item.codigo + ': ' + item.anterior + ' → ' + item.actual + ' kg; ' + (item.diferencia < 0 ? 'pérdida ' : 'sin aumento ') + 'entre ' + fechaCorta(item.fechaAnterior) + ' y ' + fechaCorta(item.fechaActual), lista));
            }
        }

        if (tieneReproduccion) {
            const totales = datos.reproduccion.eventos.reduce((acum, evento) => { acum[evento.tipo]++; return acum; }, { gestacion: 0, vacia: 0, aborto: 0, seguimiento: 0 });
            const palabraAborto = totales.aborto === 1 ? 'aborto' : 'abortos';
            const resumen = totales.gestacion + ' gestaciones, ' + totales.vacia + ' Vacía, '
                + totales.aborto + ' ' + palabraAborto + '; ' + datos.reproduccion.repetidasVacias + ' hembra(s) con 3+ Vacía.'
                + (datos.reproduccion.truncado ? ' Muestra parcial por volumen de datos.' : '');
            const recomendacion = totales.aborto || datos.reproduccion.repetidasVacias
                ? 'Revisa fechas y resultados; prioriza abortos y repetición de Vacía con el responsable reproductivo o veterinario.'
                : 'Mantén al día las palpaciones para que los servicios pendientes no se interpreten como resultado.';
            const card = crearCard(tarjetas, 'Reproducción', resumen, recomendacion, 'Resultados reproductivos por mes');
            dibujarBarras(card.canvas, datos.reproduccion.meses, [
                { campo: 'gestacion', color: COLORES.gestacion },
                { campo: 'vacia', color: COLORES.vacia },
                { campo: 'aborto', color: COLORES.aborto },
                { campo: 'seguimiento', color: COLORES.seguimiento },
            ]);
            leyenda(card.card, [
                { nombre: 'Gestación', color: COLORES.gestacion },
                { nombre: 'Vacía', color: COLORES.vacia },
                { nombre: 'Aborto', color: COLORES.aborto },
                { nombre: 'Seguimiento', color: COLORES.seguimiento },
            ]);
            if (datos.reproduccion.listaVacias.length || datos.reproduccion.listaAbortos.length) {
                const detalle = agregar('details', 'inicio-productivo__detalle', null, card.card);
                agregar('summary', '', 'Ver animales prioritarios', detalle);
                const lista = agregar('ul', '', null, detalle);
                datos.reproduccion.listaVacias.forEach((item) => agregar('li', '', item.codigo + ': ' + item.total + ' resultados Vacía en 12 meses', lista));
                datos.reproduccion.listaAbortos.forEach((item) => agregar('li', '', item.codigo + ': ' + item.total + ' aborto(s); último ' + fechaCorta(item.fecha), lista));
            }
            if (datos.reproduccion.abortosRepetidos || datos.reproduccion.repetidasVacias) {
                agregar('p', 'inicio-productivo__alerta', 'Casos prioritarios: '
                    + datos.reproduccion.abortosRepetidos + ' hembra(s) con abortos repetidos y '
                    + datos.reproduccion.repetidasVacias + ' con 3 o más resultados Vacía.', card.card);
            }
        }
    }

    global.TableroProductivoOffline = { insertar };
})(window);
