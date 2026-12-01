// Confirmación antes de eliminar registros (sin JavaScript en línea).
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (form instanceof HTMLFormElement && form.dataset.confirm) {
        if (!window.confirm(form.dataset.confirm)) {
            event.preventDefault();
        }
    }
});

// Formulario de servicio: precarga datos a partir de la ruta y del pasajero.
// Solo completa campos vacíos para no borrar lo que el usuario ya escribió.
(() => {
    const campo = (id) => document.getElementById(id);
    const completarSiVacio = (input, valor) => {
        if (input && valor && input.value.trim() === '') {
            input.value = valor;
        }
    };
    const opcionElegida = (select) => (select ? select.options[select.selectedIndex] : null);

    const ruta = campo('destino_id');
    if (ruta) {
        ruta.addEventListener('change', () => {
            const opcion = opcionElegida(ruta);
            if (!opcion || !opcion.value) {
                return;
            }
            completarSiVacio(campo('ciudad_origen'), opcion.dataset.origen);
            completarSiVacio(campo('direccion_origen'), opcion.dataset.direccionOrigen);
            completarSiVacio(campo('ciudad_destino'), opcion.dataset.destino);
            completarSiVacio(campo('direccion_destino'), opcion.dataset.direccion);
            completarSiVacio(campo('flete'), opcion.dataset.tarifa);
        });
    }

    const pasajero = campo('pasajero_id');
    if (pasajero) {
        pasajero.addEventListener('change', () => {
            const opcion = opcionElegida(pasajero);
            if (opcion && opcion.value) {
                completarSiVacio(campo('telefono_contacto'), opcion.dataset.telefono);
            }
        });
    }
})();

// Filtra las placas según el tipo de vehículo elegido en el formulario de servicio.
document.querySelectorAll('select[data-filtra]').forEach((filtro) => {
    const placas = document.getElementById(filtro.dataset.filtra);
    if (!placas) {
        return;
    }

    const aplicarFiltro = () => {
        const tipo = filtro.value;
        Array.from(placas.options).forEach((opcion) => {
            if (!opcion.value) {
                return;
            }
            const visible = tipo === '' || opcion.dataset.tipo === tipo;
            opcion.hidden = !visible;
            opcion.disabled = !visible;
        });
        const elegida = placas.options[placas.selectedIndex];
        if (elegida && elegida.disabled) {
            placas.value = '';
        }
    };

    filtro.addEventListener('change', aplicarFiltro);
    placas.addEventListener('change', () => {
        const elegida = placas.options[placas.selectedIndex];
        if (elegida && elegida.value && filtro.value === '') {
            filtro.value = elegida.dataset.tipo || '';
            aplicarFiltro();
        }
    });
    aplicarFiltro();
});

// Formulario de vehículo: sugiere las capacidades habituales según el tipo.
(() => {
    const tipo = document.getElementById('vehiculo_tipo');
    const lista = document.getElementById('capacidades_sugeridas');
    if (!tipo || !lista || !tipo.dataset.capacidades) {
        return;
    }
    let capacidades = {};
    try {
        capacidades = JSON.parse(tipo.dataset.capacidades);
    } catch (error) {
        return;
    }
    const actualizar = () => {
        lista.innerHTML = '';
        (capacidades[tipo.value] || []).forEach((valor) => {
            const opcion = document.createElement('option');
            opcion.value = valor;
            opcion.label = `${valor} pasajeros`;
            lista.appendChild(opcion);
        });
    };
    tipo.addEventListener('change', actualizar);
    actualizar();
})();

// Formulario de servicio: paradas adicionales (agregar y quitar filas).
(() => {
    const contenedor = document.getElementById('paradas');
    const lista = document.getElementById('paradas_lista');
    const plantilla = document.getElementById('plantilla_parada');
    const agregar = document.getElementById('agregar_parada');
    if (!contenedor || !lista || !plantilla || !agregar) {
        return;
    }
    const maximo = parseInt(contenedor.dataset.max || '10', 10);
    const actualizarBoton = () => {
        agregar.disabled = lista.children.length >= maximo;
    };

    agregar.addEventListener('click', () => {
        if (lista.children.length >= maximo) {
            return;
        }
        lista.appendChild(plantilla.content.cloneNode(true));
        const filas = lista.querySelectorAll('.parada-fila');
        const nueva = filas[filas.length - 1];
        if (nueva) {
            nueva.querySelector('input').focus();
        }
        actualizarBoton();
    });

    lista.addEventListener('click', (event) => {
        const boton = event.target instanceof Element ? event.target.closest('[data-quitar-parada]') : null;
        if (boton) {
            boton.closest('.parada-fila').remove();
            actualizarBoton();
        }
    });
    actualizarBoton();
})();

// Formulario de servicio: conductor y placa obligatorios salvo en Pendiente o
// Cancelado; al asignar conductor a un servicio Pendiente pasa a Asignado; y
// se pide confirmación antes de finalizar (después queda bloqueado).
document.querySelectorAll('form[data-servicio]').forEach((formulario) => {
    const estado = formulario.querySelector('#estado');
    const asignacion = formulario.querySelectorAll('[data-asignacion]');
    if (!estado) {
        return;
    }
    const sinAsignacion = ['Pendiente', 'Cancelado'];
    const actualizarObligatorios = () => {
        const requerido = !sinAsignacion.includes(estado.value);
        asignacion.forEach((campo) => {
            campo.required = requerido;
        });
    };

    estado.addEventListener('change', actualizarObligatorios);
    const conductor = formulario.querySelector('#conductor_id');
    if (conductor) {
        conductor.addEventListener('change', () => {
            if (conductor.value && estado.value === 'Pendiente') {
                estado.value = 'Asignado';
                actualizarObligatorios();
            }
        });
    }
    formulario.addEventListener('submit', (event) => {
        if (estado.value === 'Finalizado'
            && !window.confirm('Al guardar como Finalizado el servicio queda bloqueado y ya no se podrá editar. ¿Continuar?')) {
            event.preventDefault();
        }
    });
    actualizarObligatorios();
});

// Detalle del servicio: copiar el mensaje para el conductor.
document.querySelectorAll('[data-copiar]').forEach((boton) => {
    boton.addEventListener('click', async () => {
        const campo = document.getElementById(boton.dataset.copiar);
        if (!campo) {
            return;
        }
        const textoOriginal = boton.textContent;
        try {
            await navigator.clipboard.writeText(campo.value);
        } catch (error) {
            campo.focus();
            campo.select();
            document.execCommand('copy');
        }
        boton.textContent = 'Copiado ✓';
        setTimeout(() => {
            boton.textContent = textoOriginal;
        }, 2000);
    });
});
