/**
 * Validaciones del lado cliente (espejo de Validator.php).
 */
window.Validators = (function () {
  function validarDni(dni) {
    return /^\d{8}$/.test(String(dni || '').trim());
  }

  function validarRuc(ruc) {
    const limpio = String(ruc || '').trim();
    if (!/^(10|15|16|17|20)\d{9}$/.test(limpio)) {
      return false;
    }
    const factores = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];
    let suma = 0;
    for (let i = 0; i < 10; i++) {
      suma += parseInt(limpio[i], 10) * factores[i];
    }
    let digito = 11 - (suma % 11);
    if (digito === 10) digito = 0;
    if (digito === 11) digito = 1;
    return digito === parseInt(limpio[10], 10);
  }

  function normalizarPlaca(placa) {
    const limpia = String(placa || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
    if (limpia.length === 6) {
      return limpia.slice(0, 3) + '-' + limpia.slice(3, 6);
    }
    return limpia;
  }

  function validarPlaca(placa) {
    const sinGuion = normalizarPlaca(placa).replace('-', '');
    return /^[A-Z0-9]{6,7}$/.test(sinGuion);
  }

  function numeroPositivo(val) {
    const num = Number(val);
    return Number.isFinite(num) && num > 0;
  }

  return { validarDni, validarRuc, normalizarPlaca, validarPlaca, numeroPositivo };
})();
