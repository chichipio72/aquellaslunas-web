// Display transform of supplied Besselian polynomials, not a solar ephemeris.
// mu is tabulated in TT; convert its terrestrial rotation reference to supplied
// UT1 using the existing sidereal rotation rate. d/mu describe the shadow axis,
// which is a close, explicitly labelled approximation of the solar direction.
export function axisIllumination(elements, ut1Hours) {
  const coefficients = elements?.coefficients;
  if (!coefficients || !['d','mu'].every(key=>Array.isArray(coefficients[key]) && coefficients[key].length && coefficients[key].every(Number.isFinite))
    || ![elements.t0_tt_hours,elements.delta_t_seconds,ut1Hours].every(Number.isFinite)) throw Error('Falta orientación precalculada del eje');
  const t = ut1Hours + elements.delta_t_seconds / 3600 - elements.t0_tt_hours;
  const polynomial = values => values.reduceRight((sum,value)=>sum*t+value,0);
  const declination = polynomial(coefficients.d) * Math.PI / 180;
  const hourAngle = (polynomial(coefficients.mu) - 360.98564736629 * elements.delta_t_seconds / 86400) * Math.PI / 180;
  return {x:Math.cos(declination)*Math.cos(hourAngle),y:-Math.cos(declination)*Math.sin(hourAngle),z:Math.sin(declination)};
}
