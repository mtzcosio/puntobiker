/*
 * Puntobiker — JS vanilla sin build.
 * Sin scripts en línea: todo se engancha por atributos data-*.
 */
(function () {
  'use strict';

  var raiz = document.documentElement;

  /** Token CSRF para peticiones fetch (encabezado X-CSRF-Token). */
  function tokenCsrf() {
    var meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') : '';
  }

  /** fetch con CSRF y cookies de la misma origen. Para futuros módulos. */
  window.pbFetch = function (url, opciones) {
    opciones = opciones || {};
    opciones.credentials = 'same-origin';
    opciones.headers = Object.assign({ 'X-CSRF-Token': tokenCsrf(), 'X-Requested-With': 'fetch' }, opciones.headers || {});
    return fetch(url, opciones);
  };

  // Tema claro/oscuro
  document.querySelectorAll('[data-alternar-tema]').forEach(function (boton) {
    boton.addEventListener('click', function () {
      var nuevo = raiz.getAttribute('data-tema') === 'oscuro' ? 'claro' : 'oscuro';
      raiz.setAttribute('data-tema', nuevo);
      try { localStorage.setItem('pb_tema', nuevo); } catch (e) { /* modo privado */ }
    });
  });

  // Menú lateral en móvil
  var lateral = document.getElementById('lateral');
  document.querySelectorAll('[data-alternar-menu]').forEach(function (boton) {
    boton.addEventListener('click', function () {
      if (!lateral) { return; }
      var abierto = lateral.classList.toggle('abierto');
      boton.setAttribute('aria-expanded', abierto ? 'true' : 'false');
    });
  });
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape' && lateral && lateral.classList.contains('abierto')) {
      lateral.classList.remove('abierto');
    }
  });

  // Confirmación de acciones destructivas
  document.querySelectorAll('form[data-confirmar]').forEach(function (form) {
    form.addEventListener('submit', function (ev) {
      if (!window.confirm(form.getAttribute('data-confirmar'))) {
        ev.preventDefault();
      }
    });
  });

  // Evitar doble envío
  document.querySelectorAll('form[method="post"]').forEach(function (form) {
    form.addEventListener('submit', function (ev) {
      if (ev.defaultPrevented) { return; }
      if (form.dataset.enviando === '1') { ev.preventDefault(); return; }
      form.dataset.enviando = '1';
      setTimeout(function () { form.dataset.enviando = '0'; }, 4000);
    });
  });

  // Copiar al portapapeles
  document.querySelectorAll('[data-copiar]').forEach(function (boton) {
    boton.addEventListener('click', function () {
      var texto = boton.getAttribute('data-copiar');
      if (navigator.clipboard) {
        navigator.clipboard.writeText(texto).then(function () {
          var original = boton.textContent;
          boton.textContent = 'Copiado';
          setTimeout(function () { boton.textContent = original; }, 2000);
        });
      }
    });
  });

  // QR (alta de 2FA y ficha del club): se dibuja en el navegador, el contenido no sale a terceros.
  function pintarQr(lienzo, texto) {
    var qr = window.qrcode(0, 'M');
    qr.addData(texto);
    qr.make();
    var n = qr.getModuleCount();
    var margen = 4;
    var tam = lienzo.width;
    var celda = Math.floor(tam / (n + margen * 2));
    var desfase = Math.floor((tam - celda * n) / 2);
    var ctx = lienzo.getContext('2d');
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, tam, tam);
    ctx.fillStyle = '#000000';
    for (var f = 0; f < n; f++) {
      for (var c = 0; c < n; c++) {
        if (qr.isDark(f, c)) {
          ctx.fillRect(desfase + c * celda, desfase + f * celda, celda, celda);
        }
      }
    }
  }
  function dibujarQr() {
    var lienzos = document.querySelectorAll('canvas[data-qr]');
    if (!lienzos.length) { return; }
    if (typeof window.qrcode !== 'function') {
      lienzos.forEach(function (lienzo) {
        lienzo.insertAdjacentHTML('afterend', '<p class="texto-suave">No se pudo cargar el generador de QR.</p>');
      });
      return;
    }
    lienzos.forEach(function (lienzo) { pintarQr(lienzo, lienzo.getAttribute('data-qr')); });
    // Descarga en alta resolución (1024 px) para imprimir.
    document.querySelectorAll('[data-qr-descargar]').forEach(function (enlace) {
      var origen = document.getElementById(enlace.getAttribute('data-qr-descargar'));
      if (!origen) { return; }
      enlace.addEventListener('click', function () {
        var grande = document.createElement('canvas');
        grande.width = 1024;
        grande.height = 1024;
        pintarQr(grande, origen.getAttribute('data-qr'));
        enlace.href = grande.toDataURL('image/png');
      });
    });
  }
  // Imprimir (expediente del integrante)
  document.querySelectorAll('[data-imprimir]').forEach(function (boton) {
    boton.addEventListener('click', function () { window.print(); });
  });

  // Formularios largos (ficha del club): avisa si se sale con cambios sin guardar
  // (incluye enviar otro formulario de la misma página, como subir fotos).
  document.querySelectorAll('form[data-avisar-cambios]').forEach(function (form) {
    var sucio = false;
    var nota = document.querySelector('[data-aviso-cambios]');
    function marcar() {
      sucio = true;
      if (nota) { nota.hidden = false; }
    }
    form.addEventListener('input', marcar);
    form.addEventListener('change', marcar);
    form.addEventListener('submit', function () { sucio = false; });
    window.addEventListener('beforeunload', function (ev) {
      if (!sucio) { return; }
      ev.preventDefault();
      ev.returnValue = '';
    });
  });

  // Compartir la ficha de un club: menú nativo del teléfono si existe; si no, el enlace
  // lleva al recuadro del QR (que tiene «Copiar liga»).
  document.querySelectorAll('[data-compartir]').forEach(function (enlace) {
    if (!navigator.share) { return; }
    enlace.addEventListener('click', function (ev) {
      ev.preventDefault();
      navigator.share({ title: enlace.getAttribute('data-compartir-titulo') || document.title, url: enlace.getAttribute('data-compartir') })
        .catch(function () { /* cancelado por la persona */ });
    });
  });

  // Índice de la ficha: marca la sección visible.
  var indice = document.querySelector('.ficha-indice');
  if (indice && 'IntersectionObserver' in window) {
    var enlacesIndice = {};
    indice.querySelectorAll('a[href^="#"]').forEach(function (a) { enlacesIndice[a.getAttribute('href').slice(1)] = a; });
    var observador = new IntersectionObserver(function (entradas) {
      entradas.forEach(function (en) {
        if (!en.isIntersecting) { return; }
        Object.keys(enlacesIndice).forEach(function (k) { enlacesIndice[k].removeAttribute('aria-current'); });
        var activo = enlacesIndice[en.target.id];
        if (activo) {
          activo.setAttribute('aria-current', 'true');
          activo.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        }
      });
    }, { rootMargin: '-25% 0px -65% 0px' });
    Object.keys(enlacesIndice).forEach(function (k) {
      var seccion = document.getElementById(k);
      if (seccion) { observador.observe(seccion); }
    });
  }

  // El script del QR se carga al final de la página; esperar a que todo cargue.
  window.addEventListener('load', dibujarQr);

  // Mapa del directorio: tooltip con el estado y sus motoclubs (también con teclado).
  document.querySelectorAll('svg[data-mapa]').forEach(function (mapa) {
    var tip = document.querySelector('.mapa-tooltip');
    if (!tip) { return; }
    function mostrar(path, x, y) {
      tip.textContent = path.getAttribute('data-tip');
      tip.hidden = false;
      tip.style.left = (x + 14) + 'px';
      tip.style.top = (y + 14) + 'px';
    }
    mapa.addEventListener('mousemove', function (ev) {
      var path = ev.target.closest('[data-tip]');
      if (!path) { tip.hidden = true; return; }
      mostrar(path, ev.clientX, ev.clientY);
    });
    mapa.addEventListener('mouseleave', function () { tip.hidden = true; });
    mapa.addEventListener('focusin', function (ev) {
      var path = ev.target.querySelector && ev.target.querySelector('[data-tip]');
      if (!path) { return; }
      var caja = path.getBoundingClientRect();
      mostrar(path, caja.left + caja.width / 2, caja.top + caja.height / 2);
    });
    mapa.addEventListener('focusout', function () { tip.hidden = true; });
  });
})();

// Vista previa de correos: el <iframe> (mismo origen, sin scripts) toma la altura de su contenido.
(function () {
  'use strict';
  document.querySelectorAll('iframe[data-autoalto]').forEach(function (marco) {
    function ajustar() {
      try {
        var doc = marco.contentDocument;
        if (doc && doc.documentElement) {
          marco.style.height = (doc.documentElement.scrollHeight + 4) + 'px';
        }
      } catch (e) { /* sin acceso: se queda con la altura mínima */ }
    }
    marco.addEventListener('load', ajustar);
    window.addEventListener('resize', ajustar);
  });
})();

// País y estado del club o capítulo: en México el estado es de la lista; en otro país, texto libre.
(function () {
  'use strict';
  document.querySelectorAll('select[data-pais]').forEach(function (selector) {
    var contenedor = selector.closest('form') || document;
    var prefijo = selector.name.replace(/pais$/, '');
    function aplicar() {
      var local = selector.value === 'MX';
      contenedor.querySelectorAll('[data-solo-pais]').forEach(function (campo) {
        var control = campo.querySelector('select, input');
        if (!control || control.name.indexOf(prefijo + 'estado') !== 0) { return; }
        var esLocal = campo.getAttribute('data-solo-pais') === 'local';
        campo.hidden = esLocal !== local;
        control.required = esLocal === local;
      });
    }
    selector.addEventListener('change', aplicar);
    aplicar();
  });

  // Mapa de la ruta de un reto (Leaflet + teselas de OpenStreetMap). Los datos vienen en
  // data-ruta-mapa: {trazo: [[lat, lng]...], puntos: [{n, t, lat, lng}...]}. Los nombres se
  // ponen como texto (nunca como HTML).
  function dibujarMapasRuta() {
    var mapas = document.querySelectorAll('[data-ruta-mapa]');
    if (!mapas.length) { return; }
    if (!window.L) {
      mapas.forEach(function (el) {
        var aviso = el.querySelector('.reto-mapa-sin-js');
        if (aviso) { aviso.textContent = 'No se pudo cargar el mapa. Usa el botón de Google Maps o la lista de puntos.'; }
      });
      return;
    }
    var primario = getComputedStyle(document.documentElement).getPropertyValue('--primario').trim() || '#ff5500';
    mapas.forEach(function (el) {
      var datos;
      try { datos = JSON.parse(el.getAttribute('data-ruta-mapa')); } catch (e) { return; }
      el.textContent = '';
      var mapa = L.map(el, { scrollWheelZoom: false, tap: false });
      L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        referrerPolicy: 'strict-origin-when-cross-origin',
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">colaboradores de OpenStreetMap</a>'
      }).addTo(mapa);
      var limites = [];
      if (datos.trazo && datos.trazo.length > 1) {
        L.polyline(datos.trazo, { color: '#1a1a1a', weight: 7, opacity: 0.35 }).addTo(mapa);
        L.polyline(datos.trazo, { color: primario, weight: 4, opacity: 0.95 }).addTo(mapa);
        limites = limites.concat(datos.trazo);
      }
      (datos.puntos || []).forEach(function (p) {
        var esExtremo = p.t !== 'parada';
        var marca = L.circleMarker([p.lat, p.lng], {
          radius: esExtremo ? 9 : 6,
          color: p.t === 'llegada' ? '#ffffff' : primario,
          weight: 3,
          fillColor: p.t === 'llegada' ? primario : '#ffffff',
          fillOpacity: 1
        }).addTo(mapa);
        var etiqueta = document.createElement('span');
        etiqueta.textContent = (p.t === 'partida' ? 'Partida: ' : p.t === 'llegada' ? 'Llegada: ' : '') + p.n;
        marca.bindTooltip(etiqueta, { direction: 'top', offset: [0, -8] });
        limites.push([p.lat, p.lng]);
      });
      if (limites.length > 1) {
        mapa.fitBounds(limites, { padding: [28, 28] });
      } else if (limites.length === 1) {
        mapa.setView(limites[0], 13);
      }
      // La rueda del ratón solo hace zoom después de un clic en el mapa (no estorba al desplazar la página).
      mapa.once('click', function () { mapa.scrollWheelZoom.enable(); });
    });
  }
  window.addEventListener('load', dibujarMapasRuta);
})();

// Visor de parches: al dar clic en un [data-parche] se abre en grande en un <dialog>, con su
// nombre, clase, descripción y detalle; las flechas pasan a los demás parches del mismo
// [data-parches-grupo]. Todo el texto se pone con textContent (nunca como HTML).
(function () {
  'use strict';
  if (!document.querySelector('[data-parche]') || typeof HTMLDialogElement !== 'function') { return; }

  var visor = document.createElement('dialog');
  visor.className = 'parche-visor';
  visor.setAttribute('aria-labelledby', 'parche-visor-nombre');
  visor.innerHTML =
    '<div class="parche-visor-caja">' +
      '<button type="button" class="parche-visor-cerrar" data-visor-cerrar aria-label="Cerrar">&times;</button>' +
      '<div class="parche-visor-figura"></div>' +
      '<p class="parche-visor-clase"></p>' +
      '<h2 class="parche-visor-nombre" id="parche-visor-nombre"></h2>' +
      '<p class="parche-visor-descripcion"></p>' +
      '<p class="parche-visor-detalle"></p>' +
      '<div class="parche-visor-nav">' +
        '<button type="button" class="boton boton-secundario boton-chico" data-visor-paso="-1" aria-label="Parche anterior">&lsaquo; Anterior</button>' +
        '<span class="parche-visor-posicion" aria-live="polite"></span>' +
        '<button type="button" class="boton boton-secundario boton-chico" data-visor-paso="1" aria-label="Parche siguiente">Siguiente &rsaquo;</button>' +
      '</div>' +
    '</div>';
  document.body.appendChild(visor);

  var figura = visor.querySelector('.parche-visor-figura');
  var campos = {
    clase: visor.querySelector('.parche-visor-clase'),
    nombre: visor.querySelector('.parche-visor-nombre'),
    descripcion: visor.querySelector('.parche-visor-descripcion'),
    detalle: visor.querySelector('.parche-visor-detalle')
  };
  var nav = visor.querySelector('.parche-visor-nav');
  var posicion = visor.querySelector('.parche-visor-posicion');
  var grupo = [];
  var actual = 0;
  var origen = null;

  function mostrar(indice) {
    actual = (indice + grupo.length) % grupo.length;
    var boton = grupo[actual];
    var dibujo = boton.querySelector('svg, img');
    figura.textContent = '';
    if (dibujo) {
      var copia = dibujo.cloneNode(true);
      copia.removeAttribute('width');
      copia.removeAttribute('height');
      copia.removeAttribute('loading');
      copia.setAttribute('class', 'parche-visor-dibujo');
      figura.appendChild(copia);
    }
    ['clase', 'nombre', 'descripcion', 'detalle'].forEach(function (campo) {
      var texto = boton.getAttribute('data-parche-' + campo) || '';
      campos[campo].textContent = texto;
      campos[campo].hidden = texto === '';
    });
    nav.hidden = grupo.length < 2;
    posicion.textContent = (actual + 1) + ' de ' + grupo.length;
  }

  document.addEventListener('click', function (ev) {
    var boton = ev.target.closest('[data-parche]');
    if (!boton || visor.contains(boton)) { return; }
    var contenedor = boton.closest('[data-parches-grupo]');
    grupo = contenedor ? Array.prototype.slice.call(contenedor.querySelectorAll('[data-parche]')) : [boton];
    origen = boton;
    mostrar(grupo.indexOf(boton));
    visor.showModal();
  });

  visor.addEventListener('click', function (ev) {
    if (ev.target === visor || ev.target.closest('[data-visor-cerrar]')) { visor.close(); return; }
    var paso = ev.target.closest('[data-visor-paso]');
    if (paso) { mostrar(actual + parseInt(paso.getAttribute('data-visor-paso'), 10)); }
  });
  visor.addEventListener('keydown', function (ev) {
    if (grupo.length < 2) { return; }
    if (ev.key === 'ArrowRight') { mostrar(actual + 1); ev.preventDefault(); }
    if (ev.key === 'ArrowLeft') { mostrar(actual - 1); ev.preventDefault(); }
  });
  visor.addEventListener('close', function () {
    if (origen) { origen.focus(); }
  });
})();

// Hora del servidor en la pantalla del 2FA: avanza cada segundo y avisa si el reloj de este
// dispositivo difiere del servidor (los códigos TOTP fallan si la diferencia pasa la tolerancia).
(function () {
  'use strict';
  document.querySelectorAll('[data-reloj-servidor]').forEach(function (caja) {
    var servidor = parseInt(caja.getAttribute('data-reloj-servidor'), 10);
    var tolerancia = parseInt(caja.getAttribute('data-reloj-tolerancia'), 10) || 30;
    if (!servidor) { return; }
    var desfase = Date.now() - servidor; // positivo: este dispositivo va adelantado
    var hora = caja.querySelector('[data-reloj-hora]');
    var aviso = caja.querySelector('[data-reloj-diferencia]');
    var formato;
    try {
      formato = new Intl.DateTimeFormat('es-MX', { timeZone: 'America/Mexico_City', day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false });
    } catch (e) { formato = null; }
    function pintar() {
      if (formato && hora) { hora.textContent = formato.format(new Date(Date.now() - desfase)).replace(',', ''); }
    }
    pintar();
    setInterval(pintar, 1000);
    if (aviso) {
      var segundos = Math.round(desfase / 1000);
      if (Math.abs(segundos) <= 2) {
        aviso.textContent = 'Este dispositivo está en hora con el servidor. Revisa también que tu celular tenga la hora automática.';
      } else {
        aviso.textContent = 'Este dispositivo va ' + Math.abs(segundos) + ' s ' + (segundos > 0 ? 'adelantado' : 'atrasado') + ' respecto al servidor.' +
          (Math.abs(segundos) > tolerancia ? ' Si tu celular está igual, el código no coincidirá: activa la hora automática.' : ' Está dentro de la tolerancia de ' + tolerancia + ' s.');
        caja.classList.add(Math.abs(segundos) > tolerancia ? 'reloj-fuera' : 'reloj-cerca');
      }
    }
  });
})();
