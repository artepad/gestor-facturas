/* negocios.php: abre y cierra «Ver detalles» dentro de cada tarjeta. */
(function () {
  var grid = document.getElementById('ngGrid');
  if (!grid) return;
  grid.addEventListener('click', function (ev) {
    var boton = ev.target.closest('.ng-det');
    if (!boton) return;
    var abrir = boton.getAttribute('aria-expanded') !== 'true';
    boton.setAttribute('aria-expanded', String(abrir));
    boton.querySelector('span').textContent = abrir ? 'Ocultar detalles' : 'Ver detalles';
    document.getElementById(boton.getAttribute('aria-controls')).classList.toggle('ng-si-abierto', abrir);
    // Con algo abierto, la tarjeta vecina conserva su alto en vez de estirarse.
    if (abrir) grid.classList.add('ng-abierto');
    else setTimeout(function () {
      if (!grid.querySelector('.ng-si-abierto')) grid.classList.remove('ng-abierto');
    }, 280);
  });
})();
