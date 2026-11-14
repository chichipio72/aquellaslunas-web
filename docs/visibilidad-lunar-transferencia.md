# Visibilidad lunar: especificación técnica de transferencia a PHP

Revisión: 7 de noviembre de 2026. Referencia: árbol de trabajo real de Aquellas Lunas Android, incluidos archivos locales aún no versionados. Documento independiente: contiene el modelo matemático, contratos astronómicos, algoritmos y referencias numéricas sin requerir lectura de Kotlin ni nueva investigación científica. Las efemérides son responsabilidad del motor PHP existente, con las convenciones detalladas aquí.

## 1. Fundamentos y alcance

Se estima la visibilidad lunar a simple vista comparando luminancia incremental de la Luna, fondo del cielo y umbral visual de un objeto extendido. Se combinan fotometría y cielo de referencia de Schaefer con umbral de contraste Crumey/Blackwell. No es una implementación íntegra Schaefer/Hapke; no se aplica a la Luna un límite de estrellas puntuales Hecht/Schaefer. Odeh es un diagnóstico empírico independiente al mejor momento crepuscular: no habilita ni veta intervalos del contraste.

Atmósfera despejada idealizada, banda V, extinción fija. No se incorporan clima, aerosoles variables, humedad, contaminación lumínica, relieve, obstáculos, adaptación, edad o visión individual, eclipses lunares ni luz cenicienta. La porción elíptica, su luminancia media, factor de campo y margen adicional de dificultad son aproximaciones propias sin calibración observacional. Los estados no son probabilidades ni promesas de detección. La resolución temporal del buscador no expresa precisión física.

Se revisaron las reglas AGENTS.md y README.md: exactitud científica; distinción entre ausencia y fallo; observador con coordenadas, elevación y zona IANA conservadas; cálculo local sin dependencia de mini PC o servicios. La adquisición de coordenadas y resolución de zona son externas al modelo. El agente web deberá aplicar también las reglas de su repositorio. No se cambian ciencia ni producto para forzar coincidencias entre motores.

## 2. Convenciones y precisión

Usar double IEEE-754 binary64, sin redondeos intermedios. Punto decimal en fórmulas. En este documento ^ significa potencia: en PHP usar ** o pow(), **nunca XOR ^**. log10 es decimal; exp es base e. Las funciones trigonométricas reciben radianes. atan2 recibe primero y y después x.

```text
rad(x) = x / 180 * π
deg(x) = x * 180 / π
flux(m) = 10^(-0.4*m)
clamp(x,a,b) = min(max(x,a),b)
```

Esas conversiones reproducen Math.toRadians/toDegrees de JVM; algunas utilidades geométricas del adaptador usan x*π/180. El orden de operaciones y las bibliotecas trigonométricas pueden afectar los últimos bits. No simplificar algebraicamente para cotejar valores de referencia.

Observador inmutable:

| Dato | Contrato |
|---|---|
| latitudeDegrees | WGS84 geodética, norte positivo, finita, [−90,+90] grados |
| longitudeDegrees | Este positivo, finita, [−180,+180] grados |
| elevationMeters | Sobre nivel del mar, finita, [−500,+10000] m |
| zone | Identificador IANA explícito; valor por defecto Android: UTC |

La elevación interviene en topocentría y en la refracción de salida/puesta del proveedor, pero no reduce la extinción de contraste k. No deducir zona de longitud, reemplazarla por zona del servidor/teléfono, ni guardar un offset como sustituto. No redondear coordenadas para caché.

AR en horas; declinación en grados; marco topocéntrico en ecuador/equinoccio verdadero de fecha. Alturas geométricas del centro sin refracción, grados. Distancias observador–astro en km. Diámetro completo topocéntrico sin deformación atmosférica. Acimut, si se devuelve: norte 0°, este 90°, sentido horario [0,360); nulo si abs(cos(altura en radianes))<=1e-12. El acimut no entra en las ecuaciones de visibilidad.

Instantes UTC con orden absoluto. Para fidelidad conservar epochSecond entero y nano normalizado 0..999999999 en enteros de 64 bits, en lugar de un único float de época. DateTimeImmutable sirve para fechas/presentación pero su microsegundo no representa fin−1 ns: conservar la pareja internamente. Sólo al construir el tiempo astronómico convertir a double.

Dominio del proveedor: [1900-01-01T00:00:00Z,2101-01-01T00:00:00Z). evaluate depende de la validación del proveedor. next exige t>=mínimo y t+604800 s<=máximo; nunca acorta silenciosamente el horizonte. UTC aproxima UT1; TT y Delta-T pertenecen al proveedor. No se introducen segundos intercalares explícitos en la aritmética de búsqueda.

Fechas civiles según zona y transiciones IANA. Inicio del día: primer instante válido; si medianoche cae en un hueco, avanzar al primer horario válido; si se repite, elegir el offset anterior/primera ocurrencia. Para una hora local genérica, reproducir atZone: desplazar adelante por la duración del hueco y preferir offset anterior en solapamientos. Una fecha omitida puede tener inicio igual al de la siguiente. Sumar día civil no es sumar 86400 s. Los siete días de búsqueda sí son 604800 s transcurridos. Usar tzdb compatible al comparar referencias históricas.

## 3. Dependencias astronómicas PHP

### 3.1 Posición de Sol y Luna

position(body,instant,observer,refraction=NONE) debe devolver al menos:

```text
topocentric.rightAscensionHours
topocentric.declinationDegrees
topocentricDistanceKm
geometricHorizon.altitudeDegrees
angularDiameterDegrees
```

Cuerpos SUN y MOON, mismo instante/observador. El modelo pide NONE. No sustituir por coordenadas geocéntricas, eclípticas o alturas aparentes. Diámetro Android:

```text
Ddeg=deg(2*asin(radiusKm/topocentricDistanceKm))
radiusKm(MOON)=1737.4
radiusKm(SUN)=695700.0
```

El diámetro solar no interviene en el contraste. Proveedor de referencia: Astronomy Engine Kotlin 2.1.19, tag v2.1.19, commit 61dc07020aaa6885d2c7f688a4d82beaf6edb9ef; fuente original SHA-256 b698f7564fdbd6db78fa5777778c2538b377c1506470dfaa5669c57399c81c9a, licencia MIT. Su tiempo UT y conversión de distancias:

```text
utDays=(epochSecond-946728000+nano/1e9)/86400.0
KM_PER_AU=1.4959787069098932e8
```

Android obtiene vector geocéntrico con aberración corregida y rotación J2000→ecuador de fecha. Para Sol resta al vector geocéntrico J2000 el vector WGS84 del observador J2000, rota a ecuador de fecha y convierte a esféricas. Para Luna usa equator topocéntrica, época OfDate y aberración corregida. El horizonte se calcula con esas AR/declinación sin refracción. No basta corregir sólo altura mediante una paralaje escalar. El motor PHP debe resolver precesión, nutación, tiempo de luz, aberración, posición terrestre y topocentría coherentes; no se pide reimplementar todo ese proveedor dentro del modelo de visibilidad.

### 3.2 Fase creciente/menguante

lunarPhase(instant).waxing se usa sólo en Odeh, al mediodía local. Android define cycle como longitud eclíptica geocéntrica Luna−Sol normalizada [0,360) y waxing=(cycle<180). No inferirlo de una derivada numérica de iluminación. La fase/iluminación geocéntrica del motor no sustituye la fase topocéntrica de §5.

### 3.3 Salidas y puestas por día civil

dailyEvents(date,observer) devuelve todos los eventos SUN y MOON, con instant UTC y direction RISING/SETTING, ordenados y dentro de [inicio civil,inicio civil del día siguiente). Lista vacía válida en día polar o fecha omitida; fallo real se propaga.

Salida/puesta del **borde superior con refracción estándar**, no centro en 0° ni mínimo de visibilidad 2°. Para estos eventos el proveedor usa radio solar 695700 km y radio lunar **1738.1 km**, diferente de los 1737.4 km del diámetro fotométrico. Busca el borde a altura −(34/60)*densidadRelativa grados. Borde=altura geométrica del centro+deg(asin(radio/distanciaTopo)). metersAboveGround=0: declive de horizonte cero, sin depresión añadida por elevación sobre el mar.

Para toda elevación aceptada por el observador, la atmósfera de salida/puesta queda en esta rama del proveedor:

```text
T0=288.15 K; P0=101325 Pa
T=T0-0.0065*elevationMeters
P=P0*(T0/T)^(-5.25577)
densidadRelativa=(P/T)/(P0/T0)
```

No aplicar esta densidad a k o al cielo de contraste.

Algoritmo del adaptador: para cada dirección comenzar cursor=max(inicio−1 s,mínimo); buscar próxima raíz hasta fin, con límite (fin−cursor)/86400 s; convertir raíz a milisegundos de época; exigir avance; excluir raíz>=fin; incluir si raíz>=inicio; continuar en raíz+1 s y ordenar ambas direcciones. Si inicio==fin, listas vacías. Exigir inicio dentro del dominio y fin<=máximo. Tolerancia temporal de búsqueda del proveedor: aproximadamente 0.1 s. Conversión de raíz: round((utDays+10957.5)*86400000) a entero, empate al par, reconstruir instante en ms. PHP debe seleccionar redondeo al par si pretende esa equivalencia, no su empate por defecto alejándose de cero.

Los crepúsculos −6°,−12°,−18° del centro sin refracción forman parte de dailyEvents Android pero sus listas no son necesarias aquí: se usa la altura solar directamente.

### 3.4 Fases principales para el ensayo de nueva

La búsqueda de visibilidad no requiere fases principales. Para el ensayo, Android obtiene NEW en phasesBetween([2026-11-01T00:00Z,2026-11-16T00:00Z)). Se puede usar directamente el instante ancla de §11.

Su adaptador admite rangos de hasta 366 días y fija brackets por meses UTC: por mes intersectado y fases 0/90/180/270°, cursor=max(inicio del mes−1 s,mínimo), buscar raíz hasta inicio del mes siguiente, convertir a ms, excluir >=fin del mes, incluir si pertenece al mes y rango pedido, continuar desde raíz+1 s, ordenar. Los brackets fijos evitan cambios por límites arbitrarios de consulta. Un proveedor PHP diferente puede encontrar raíces ligeramente distintas; para verificar el buscador usar el ancla explícita.

## 4. Separación angular espacial estable

Usar centros topocéntricos, no diferencia de longitudes o AR:

```text
vector(ARhoras,Decgrados):
  a=rad(ARhoras*15); d=rad(Decgrados)
  devolver (cos(d)*cos(a),cos(d)*sin(a),sin(d))
u=vector(Sol); v=vector(Luna)
x=u.y*v.z-u.z*v.y
y=u.z*v.x-u.x*v.z
z=u.x*v.y-u.y*v.x
rho=deg(atan2(sqrt(x*x+y*y+z*z),u.x*v.x+u.y*v.y+u.z*v.z))
```

rho en grados [0,180]. Esta fórmula no necesita clamp ni acos.

## 5. Evaluación instantánea completa

### 5.1 Geometría

Obtener position(SUN,t,o,NONE) y position(MOON,t,o,NONE).

```text
R=distancia observador–Sol en km
d=distancia observador–Luna en km
rho=separación de §4, grados
r=sqrt(R*R+d*d-2*R*d*cos(rad(rho)))
alpha=deg(acos(clamp((d-R*cos(rad(rho)))/r,-1.0,1.0)))
f=(1+cos(rad(alpha)))/2
hm=altura geométrica del centro lunar, grados
hs=altura geométrica del centro solar, grados
Ddeg=diámetro lunar completo topocéntrico, grados
```

alpha=0° en llena, 180° en nueva. La distancia solar finita interviene: no usar 180−rho. No hay corte por porcentaje iluminado.

### 5.2 Masa de aire y extinción

```text
k=0.25                         # magnitudes V / masa de aire
X(h):
  si h<0: devolver 40.0
  s=sin(rad(h))
  devolver 1/(s+0.025*exp(-11*s))
```

Luna usa X(max(hm,0)), incluso estando bajo el horizonte. Sol usa X(hs), cuya rama negativa es 40. En cero la expresión da también 40. No aplicar otra corrección atmosférica o de elevación.

### 5.3 Luminancia del cielo

Ejecutar preservando grados en exponentes empíricos:

```text
h0=max(hm,0.0)
p=max(rho,0.25)
x=X(h0)
Tm=flux(k*x)
Ts=flux(k*X(hs))
F=6.2e7/p^2+10^(6.15-p/40.0)+10^5.36*(1.06+cos(rad(p))^2)
K=1e-5/(π*1.11e-15)
BD=flux(-26.74+11.05+43.27)*(1-Tm)*(F*Ts+440000.0*(1-Ts))
BT=flux(-26.74+11.05+32.5-hs-(90.0-h0)/(360.0*k))*(100.0/p)*(1-Tm)
z=rad(90.0-h0)
BN=(136e-5/π)*(0.4+0.6/sqrt(1-0.96*sin(z)^2))*flux(k*(x-1))
B=BN+min(BD,BT)*K
```

B y BN: cd/m². BD/BT conservan unidades originales de brillo de la fórmula publicada y se convierten con K. Fondo nocturno 136 nL: conversión utilizada 136*10^-5/π cd/m²; no aplicar K a BN. La unión solar es min, sin corte día/noche arbitrario. El clamp p>=0.25° evita singularidad de aureola solar; no cambia rho en fase/Odeh ni es umbral de visibilidad. No sumar dispersión de la propia Luna a separación cero (contaría el objeto como fondo). No extrapolar ciclo solar de once años.

### 5.4 Señal lunar y área de porción brillante

```text
D=rad(Ddeg)                         # radianes
W=D*f                              # radianes
B=fondo de §5.3
si W<=1e-12:
  devolver {sky:B,lunarLuminance:0.0,threshold:+infinito,
            margin:0.0,widthArcMinutes:0.0}
mV=-12.73+0.026*alpha+4e-9*alpha^4+5*log10(d/384400.0)
E=2.54e-6*flux(mV+k*X(max(hm,0.0)))  # lux
Omega=π*D*D/4*f                     # sr, área iluminada aproximada
L=E/Omega                          # cd/m²
A=π/4*min(D,7*W)*W                  # sr, elipse para el umbral
widthArcMinutes=deg(W)*60
```

384400.0 km es distancia convencional de referencia, no media orbital recalculada. Omega se usa para luminancia; A para umbral: no confundirlas. El eje mayor min(D,7W) limita relación de aspecto a 7, aproximación inspirada en el dominio de formas discutido por Crumey. No integrar todo el creciente extremadamente alargado como si fuera uniforme, ni reemplazarlo por un disco circular de ancho W. La luminancia media y ley integrada son especialmente inciertas para crecientes extremos, sin distribución Hapke por punto.

### 5.5 Umbral Crumey completo

Con B en cd/m² y A en sr:

```text
u=B^(-0.25)
Ricco=(sqrt(5.949e-8*u*u-2.389e-7*u+2.459e-7)
       +4.120e-4*u-4.225e-4)^2
Cinf=sqrt(9.606e-6*u*u-4.112e-5*u+5.019e-5)
       +4.837e-3*u-4.884e-3
logB=log10(B)
upperQ=1.146-0.0885*log10(3.4)
si B<0.193:
  q=0.6
si no, si B<3.4:
  q=0.6+(upperQ-0.6)*(logB-log10(0.193))/(log10(3.4)-log10(0.193))
si no:
  q=1.146-0.0885*logB
Clab=((Ricco/A)^q+Cinf^q)^(1/q)
threshold=2*Clab
C=L/B
margin=L/B/threshold
```

Ricco es la función R(B) de área por contraste, distinta de la distancia solar R. Interpolación q lineal en log10(B), une exactamente extremos; no sustituir por aproximaciones segmentadas originales con pequeños saltos. threshold ya incluye el factor de campo 2: no duplicarlo. C es incremento ΔL/Lcielo, no (L−B)/B.

### 5.6 Clasificación y salida

```text
si hm<2.0 O margin<1.0: NO_VISIBLE
si no, si margin<2.0: VISIBLE_EXPERIMENTADOS
si no: VISIBLE
```

Igualdad en 2°, margen 1 y 2 incluida en el estado superior respectivo. Ninguna penalización adicional entre 2° y 5°. Calcular magnitudes aun bajo el horizonte y después clasificar. Sin histéresis ni preferencias de instrumentos.

Android comprueba finitud de hm,hs,rho,B,L,margin y lanza error si falla. threshold puede ser +infinito en la rama degenerada; no reemplazar por cero. JSON no admite infinito: representarlo explícitamente (por ejemplo null más indicador) sin alterar el valor lógico del cálculo. Los errores del proveedor y NaN nunca se convierten en NO_VISIBLE.

Evaluation contiene instant=t exacto; visibility; moonAltitudeDegrees=hm; sunAltitudeDegrees=hs; sunMoonSeparationDegrees=rho sin clamp; illuminatedFraction=f; crescentWidthArcMinutes=ancho de §5.4; skyLuminanceCdPerSquareMeter=B; lunarLuminanceCdPerSquareMeter=L; thresholdContrast=threshold y contrastMargin=margin. Los últimos dos son adimensionales. La rama W≈0 devuelve ancho cero aunque W calculado no sea exactamente cero.

## 6. Búsqueda completa de la primera oportunidad

Una oportunidad es el primer intervalo continuo muestreado con categoría distinta de NO_VISIBLE. Cambiar entre experimentados y ordinaria no divide la ventana. Inicio inclusivo, fin exclusivo. Si ya es visible, comienza exactamente en t, sin buscar el inicio pasado, y conserva la evaluación actual en atStart.

Primitivas temporales: millisEntre(a,b)=Duration.between(a,b).toMillis(); para duraciones positivas trunca fracción submilisegundo. divEntera trunca hacia cero (intdiv PHP). Sumar ms conserva la fracción preexistente del instante, no redondea toda su época. Grilla anclada en t original, incluidas sus fracciones.

```text
visible(e) = e.visibility != NO_VISIBLE

transition(a,b):
  lo=a; hi=b
  mientras millisEntre(lo.instant,hi.instant)>15000:
    dt=divEntera(millisEntre(lo.instant,hi.instant),2)
    mid=evaluate(lo.instant+dt milisegundos,observer)
    si (mid.visibility==NO_VISIBLE)==(lo.visibility==NO_VISIBLE): lo=mid
    si no: hi=mid
  devolver hi

next(t,observer):
  end=t+604800 segundos
  exigir t>=MIN y end<=MAX
  current=evaluate(t,observer)
  previous=current
  first=current si visible(current), si no null
  best=first

  result(last,clipped):
    exigir first y best no nulos
    ref=crescentReference(fechaLocal(first.instant,observer.zone),observer)
    devolver {current,
      opportunity:{startInclusive:first.instant,endExclusive:last,
        visibleNow:visible(current),atStart:first,bestSample:best,
        endLimitedBySearch:clipped,odehReference:ref},
      searchLimitExclusive:end}

  cell=t
  mientras cell<end:
    cellEnd=min(cell+300 segundos,end)
    cursor=cell+60 segundos
    mientras cursor<=cellEnd:
      sampleTime=end-1 nanosegundo si cursor==end, si no cursor
      sample=evaluate(sampleTime,observer)
      si first==null Y visible(sample):
        first=transition(previous,sample); best=first
      si no, si first!=null Y NO visible(sample):
        devolver result(transition(previous,sample).instant,false)
      si first!=null Y visible(sample) Y sample.margin>best.margin:
        best=sample
      previous=sample
      cursor=cursor+60 segundos
    cell=cellEnd
  si first==null:
    devolver {current,opportunity:null,searchLimitExclusive:end}
  si no: devolver result(end,true)
```

transition compara sólo visible/invisible y retorna hi: lado visible al entrar, invisible al salir. No devolver lo ni el punto medio. Bracket final <=15 s; no raíz exacta. Las evaluaciones de bisección no actualizan best salvo first; luego best sólo mejora por muestras de grilla con comparación estricta >. Empates conservan primera muestra. bestSample no es máximo matemático certificado.

Todas las celdas de cinco minutos se examinan cada minuto, incluso con extremos invisibles. No optimizar refinando sólo cambios entre extremos de cinco minutos: perdería ventanas completas. Ventanas de duración mayor que un minuto del modelo continuo no pueden esconderse entre muestras; una subminuto sí puede perderse. No hay garantía arbitraria de completitud ni de separar dos transiciones en el mismo minuto. Desfasar t cambia brackets y bestSample dentro de la resolución prevista.

Última muestra end−1 ns para respetar exclusión de end, incluso cuando coincide con MAX. endLimitedBySearch=true significa que el final está recortado por el horizonte. searchLimitExclusive es siempre t+7 días, aunque se devuelva al cerrar la primera ventana sin examinar las siguientes. Una oportunidad nula es ausencia dentro del horizonte/resolución, no error o imposibilidad eterna. Fallos de evaluate o del diagnóstico durante result se propagan; null legítimo de Odeh no es fallo.

## 7. Diagnóstico Odeh completo

Entrada fecha civil date y observador. Salida null o {instant,arcOfVisionDegrees,crescentWidthArcMinutes,v,zone,waxing}.

```text
noon=instante de date a las 12:00 en zona del observador
si noon<MIN o noon>=MAX: devolver null
waxing=lunarPhase(noon).waxing
candidatos=[date-1 día civil,date,date+1 día civil]
conservar d con inicioCivil(d)>=MIN e inicioCivil(d+1)<=MAX
days=[dailyEvents(d,observer) para cada d conservado]
solar=eventos SUN concatenados, filtrados por:
  fechaLocal(event.instant)==date Y
  direction==(SETTING si waxing, si no RISING)
si cantidad(solar)!=1: devolver null
sun=único evento solar
si waxing:
  moon=primera puesta lunar de days estrictamente posterior a sun
si no:
  moon=última salida lunar de days estrictamente anterior a sun
si no existe moon: devolver null
lag=DurationEntre(sun.instant,moon.instant).toMillis()
best=sun.instant+intdiv(lag*4,9) milisegundos
m=position(MOON,best,observer,NONE)
s=position(SUN,best,observer,NONE)
rho=separación3D(m.topocentric,s.topocentric)
W=m.angularDiameterDegrees*30*(1-cos(rad(rho)))
hm=m.geometricHorizon.altitudeDegrees
hs=s.geometricHorizon.altitudeDegrees
si W<=0 O W>1.0 O hs fuera de [-18.0,0.0] O hm<0.0: devolver null
ARCV=hm-hs
v=ARCV-(-0.1018*W*W*W+0.7319*W*W-6.3226*W+7.1651)
si v>=5.65: zone=A_NAKED_EYE
si no, si v>=2.0: zone=B_OPTICAL_AND_POSSIBLY_NAKED_EYE
si no, si v>=-0.96: zone=C_OPTICAL_ONLY
si no: zone=D_NOT_VISIBLE
devolver {instant:best,arcOfVisionDegrees:ARCV,
  crescentWidthArcMinutes:W,v,zone,waxing}
```

ARCV grados; W minutos de arco: Ddeg*30 es semidiámetro en minutos. **No es el ancho D*f del contraste**: aquí se usa cos(rho), no cos(alpha). Se incluyen hs=−18, hs=0, hm=0 y W=1. Para menguantes lag negativo, toMillis y división entera truncan hacia cero. No usar floor ni multiplicar por 4.0/9 para construir el instante exacto. La fórmula equivale a salida solar−(4/9)*(salida solar−salida lunar), con reglas enteras indicadas. La aplicación matutina por simetría no es calibración independiente.

A=simple vista; B=óptica y posible simple vista; C=sólo óptica; D=no visible según Odeh. B no se transforma automáticamente en ninguna categoría principal. Diagnóstico sólo para 0<W<=1 minuto, crepúsculo real y eventos existentes. No inventar salidas/puestas polares, extender la búsqueda a otras fechas ni usar Odeh a cualquier hora. Se examinan exactamente los tres días indicados.

## 8. Redondeo de presentación

```text
s=epochSecond(t)                  # entero inferior; nano no interviene
roundedEpochSecond=floor((s+150)/300)*300
rounded=Instant(roundedEpochSecond,0)
```

Equivalente a Math.floorDiv(s+150,300)*300. PHP: q=intdiv(s+150,300); si numerador<0 y resto!=0, q=q−1; devolver q*300. Empate a 150 s hacia múltiplo posterior. Convertir después a zona IANA. Mantener instantes originales para cálculo, caché y ventanas; redondeo puede mostrar inicio y fin iguales en una ventana real breve. No redondear una hora local ambigua por DST.

Ejemplo 2026-11-01T23:58:00Z → 2026-11-02T00:00:00Z. evaluate(t).instant conserva t.

## 9. Capa equivalente a HomeMoonVisibilitySource y textos

Devuelve result=next, riseNote, nextChange y approximateStart=redondeo de startInclusive o null. El código actual calcula approximateStart en la fuente antes de presentar textos; las fórmulas del motor no cambiaron con esa integración.

### 9.1 Próximo cambio de categoría

Si current es NO_VISIBLE: nextChange=startInclusive o null. Si ya es visible:

```text
end=opportunity.endExclusive
previous=current; changed=null; t=min(now+60 s,end)
mientras t<=end y t>previous.instant:
  e=evaluate(end-1 ns si t==end y endLimitedBySearch, si no t)
  si e.visibility!=previous.visibility:
    left=previous; right=e
    mientras millisEntre(left.instant,right.instant)>15000:
      mid=evaluate(left.instant+intdiv(millisEntre(left.instant,right.instant),2) ms)
      si mid.visibility==left.visibility: left=mid
      si no: right=mid
    changed=right.instant; terminar bucle
  si t==end: terminar bucle
  previous=e; t=min(t+60 s,end)
nextChange=changed si existe; si no end cuando no está recortado; si no null
```

Compara categoría completa, por lo que detecta EXPERIMENTADOS→VISIBLE. El planificador de pantalla combina este instante con otros límites, incluido siguiente comienzo de día civil, seleccionando mínimo futuro. No calcular efemérides durante cada renderizado.

### 9.2 Nota asociada a próxima salida lunar

1. Si current.hm>=0, devolver null.
2. Obtener dailyEvents para fecha local de now y siguiente. Seleccionar primera salida lunar >=now; sin ella, null.
3. Agregar eventos del día civil posterior a la fecha local de esa salida. Seleccionar primera puesta lunar estrictamente posterior a salida; sin ella, null. El paso lunar puede cruzar medianoche.
4. Si oportunidad nula o startInclusive>=puesta, NOT_THIS_PASS.
5. previous=salida; t=min(previous+60 s,startInclusive). Mientras t>previous, evaluar. Al encontrar hm>=2, bisecar por altura >=2 entre previous y t hasta bracket<=15 s, con semianchos enteros en ms, conservando right en >=2. Si evaluate(right) es visible, devolver null (no advertir por la mera espera hasta 2°); si no, terminar bucle. Mientras hm<2: previous=t; t=min(t+60 s,startInclusive).
6. Si fechaLocal(startInclusive)>fechaLocal(salida), TOMORROW.
7. hs=atStart.sunAltitudeDegrees: si −18<=hs<=0 comparar altura solar en startInclusive+60 s; si aumenta, DAWN; en otro caso DUSK. Si hs<−18, NIGHT. En otro caso LATER.

Sólo los errores ordinarios del cálculo de nota se capturan y devuelven nota null; cancelación se relanza. Los fallos del motor o nextChange no se convierten en nota ni ausencia.

### 9.3 Presentación

Pendiente (moonVisibility=null): “Calculando visibilidad…”. Error (Reading.Unavailable): “No se pudo calcular la visibilidad”. Disponible y current visible: “Visible ahora”, secundario “Observadores experimentados” sólo para VISIBLE_EXPERIMENTADOS. Invisible sin oportunidad: “Sin oportunidad en los próximos siete días”. Invisible con oportunidad: “{día}, alrededor de las {hora}”, secundario según **atStart**, no bestSample.

Día de approximateStart: “Hoy”, “Mañana” o formato d MMM, locale es-AR, comparado con fecha local de now. Hora HH:mm; si hora local tiene más de un offset válido, HH:mm más “ · UTC” y offset ±HH:mm (UTC cero +00:00). Día se determina después de redondear.

Sufijos NOT_THIS_PASS/DUSK/DAWN/NIGHT/TOMORROW/LATER, respectivamente: “, pero no será visible”; “, pero será visible recién al atardecer”; “, pero será visible recién al amanecer”; “, pero será visible recién por la noche”; “, pero será visible recién mañana”; “, pero será visible recién más tarde”. Sólo acompañan una salida: estar sobre el horizonte no afirma visibilidad a simple vista.

## 10. Rendimiento y caché

Cada evaluate hace dos posiciones; el resto son operaciones escalares. Peor barrido: 10080 muestras posteriores más current, unas 20162 llamadas a position antes de bisección/Odeh. Horizonte divisible por 300 s sin cola parcial. Cada transición de un minuto requiere normalmente dos evaluaciones para llegar a 15 s. Termina al cerrar la primera oportunidad.

Fuente Android: una sola entrada de resultado por (Instant exacto,ObserverLocation completo), incluyendo elevación y zona IANA. Instancia de proveedor fija. Clima e instrumentos no están en clave porque no intervienen. Mismo dato devuelve resultado anterior tras comprobar cancelación; cambiar tiempo, coordenadas o zona impide reutilizar esa coincidencia.

Durante cada carga: caché local de posiciones por (body,instant), caché de días por fecha inicializada con knownDays. Claves abreviadas correctas porque observador/refraction son fijos durante la carga. knownDays debe ser del mismo observador/proveedor. Para caché PHP global agregar observador, refracción y versión del modelo/proveedor, y tzdb cuando corresponda. Sin redondeo ni interpolación. Reutilizar posiciones de next al localizar nextChange.

La carga Android es sincronizada, cachés temporales se descartan al acabar, cancelación se verifica al entrar, antes de cada posición/día y antes de publicar. Sólo se asigna la entrada final completa. No publicar parciales ni retener callbacks de una solicitud anterior. En web aislar usuarios/lugares, capturar un único now explícito y ejecutar fuera de renderizados. Cancelar solicitudes sustituidas.

No reducir barrido a cinco minutos ni extender “visible ahora” hasta puesta sin revisar categoría. Caché duradera o interpolación serían optimizaciones nuevas sujetas a equivalencia numérica; no son parte del comportamiento actual.

## 11. Casos numéricos de referencia

Valores de la ejecución independiente anterior de las once pruebas originales: Astronomy Engine 2.1.19, Kotlin 2.0.21, JDK 17, Gradle 8.13. Son regresión numérica/comportamiento; no observaciones ni segunda efeméride independiente. Últimos bits pueden variar por plataforma. Esta tarea documental no afirma una nueva ejecución.

### 11.1 Buenos Aires: evaluaciones puntuales

Observador en todos los casos: latitud −34.6037°, longitud −58.3816°, elevación 25.0 m, zona America/Argentina/Buenos_Aires. Offset noviembre de 2026: UTC−03:00.

| Local | UTC | Estado | hm ° | hs ° | rho ° | f | margen |
|---|---|---|---:|---:|---:|---:|---:|
| 2026-11-24 22:00 | 2026-11-25T01:00:00Z | VISIBLE | 14.228783400128563 | −22.84321373807805 | 171.36785025929788 | 0.994363389707247 | 5236071.306831982 |
| 2026-11-17 16:00 | 2026-11-17T19:00:00Z | VISIBLE | 40.612314474518236 | 43.008279787677594 | 94.04229324554319 | 0.5365645758020954 | 46.1847753067451 |
| 2026-11-20 17:00 | 2026-11-20T20:00:00Z | VISIBLE | 16.015174725112857 | 31.160904498628554 | 130.1624960415857 | 0.8232216788326301 | 24.632224481419357 |
| 2026-11-09 12:00 | 2026-11-09T15:00:00Z | NO_VISIBLE | 74.11939496572843 | 70.4926944693135 | 6.122878928827042 | 0.0028674139391398623 | 0.011129889471298941 |
| 2026-11-07 05:15 | 2026-11-07T08:15:00Z | VISIBLE | 8.446497988730812 | −6.763529405659199 | 22.28149235042099 | 0.0375239428122231 | 75.0988972633531 |

### 11.2 Buenos Aires, 9 de noviembre

Nueva geocéntrica del proveedor: **2026-11-09T07:02:42.398Z**, 04:02:42.398 local. Ancla del siguiente ensayo.

Barrido evaluate desde 2026-11-09T21:30:00Z (18:30 local), sumando 0,10,20,…,7200 s inclusive: todas NO_VISIBLE. Máximo margen entre muestras con hm>=2: **0.04102442846899723**. Ninguna breve ventana vespertina de simple vista con esta atmósfera.

crescentReference(2026-11-09):

```text
instant=2026-11-09T22:49:52.550Z       # 19:49:52.550 local
arcOfVisionDegrees=7.870893025968556
crescentWidthArcMinutes=0.14874534921110538
v=1.6303919780228426
zone=C_OPTICAL_ONLY
waxing=true
```

### 11.3 Buenos Aires, primera oportunidad del 10 de noviembre

Entrada next exacta: **2026-11-09T07:02:42.398Z**, mismo observador.

```text
current.visibility=NO_VISIBLE
searchLimitExclusive=2026-11-16T07:02:42.398Z
startInclusive=2026-11-10T22:30:42.398Z
endExclusive=2026-11-10T23:57:12.398Z
visibleNow=false
atStart.visibility=VISIBLE_EXPERIMENTADOS
atStart.moonAltitudeDegrees>=2
bestSample.visibility=VISIBLE
bestSample.contrastMargin=368.98222556247663
endLimitedBySearch=false
```

Local día 10: **19:30:42.398–20:57:12.398**. Redondeado 19:30–20:55. Categoría difícil al comienzo, luego ordinaria. Los límites dependen de grilla anclada en .398; no son raíces universales para toda entrada.

Diagnóstico adjunto, fecha local 2026-11-10:

```text
instant=2026-11-10T23:16:59.131Z       # 20:16:59.131 local
arcOfVisionDegrees=18.28809860443917
crescentWidthArcMinutes=0.7771158450248381
v=15.642165703548956
zone=A_NAKED_EYE
waxing=true
```

Barrido independiente desde día 10 a las 19:00 local cada 10 s durante 7200 s inclusive: primera muestra visible a <=20 s del inicio del buscador, última visible a <=20 s del fin; exactamente dos cambios booleanos. Prueba Odeh del día 9 exige V dentro de ±0.01 de 1.6304 y zona C. No usar tolerancia de búsqueda como tolerancia fotométrica.

### 11.4 Pacífico: ventana muy marginal

Latitud −40°, longitud −155°, elevación 0 m, zona Etc/GMT+10 (**UTC−10**, signo invertido IANA). Base 2026-11-10T05:30:00Z; next(base+desfase):

| Desfase s | Inicio UTC 2026-11-10 | Fin UTC 2026-11-10 | mejor margen |
|---:|---|---|---:|
| 0 | 05:46:30Z | 05:49:00Z | 1.0057603524772785 |
| 19 | 05:46:34Z | 05:49:04Z | 1.0054166794591202 |
| 43 | 05:46:28Z | 05:49:13Z | 1.0060279871693856 |
| 59 | 05:46:29Z | 05:49:14Z | 1.0057924553572724 |

bestSample VISIBLE_EXPERIMENTADOS y hs al inicio <0 en los cuatro casos. Tarde local del día 9. Barrido cada 10 s desde base hasta base+1800 s inclusive: dos cambios booleanos. Para cada desfase, duración 120..180 s, diferencia del inicio respecto de primera muestra visible <=20 s, fin respecto de última <=25 s. Es una prueba de resolución cerca del umbral, no predicción observacional robusta.

### 11.5 Regresiones completas de comportamiento

**Ventana sintética:** origen=2026-11-01T00:00:00Z; en position conservar distancias y diámetro del proveedor real, reemplazar AR/declinación por (0 h,0°) Sol y (6 h,0°) Luna, altura solar −30° y lunar max(−80,2+(H*H−(s−c)*(s−c))/10000). s=milisegundos desde origen/1000.0; c=155,H=65. dailyEvents devuelve listas vacías. Origen y origen+300 s invisibles. next(origen+offset) para offsets 0,7,14,21,28,35,42,49,56 s: inicio a <=15 s de origen+90 s, fin a <=15 s de origen+220 s, duración 100..150 s. Conserva deliberadamente distancias/diámetros reales, alterando sólo campos indicados.

**Sin penalización baja:** misma fuente c=155,H=170. next(origen) ya visible, altura inicial [2,5]; cada segundo entre s=0 y 350 exactamente un cambio booleano.

**Altura inclusiva:** t=2026-11-17T19:00:00Z, Buenos Aires. Conservar posiciones salvo altura geométrica solar −30°, lunar altura probada y altura aparente de ambos 50° (para detectar uso indebido). hm=1.999 → NO_VISIBLE; hm=2.0 → VISIBLE; hm=2.00,2.01,…,5.00 todos VISIBLE con margen monótonamente no decreciente.

**Ya visible:** next(2026-11-17T19:00:00Z,BA): current VISIBLE, visibleNow=true, inicio=t exacto, atStart=current, límite=t+7 días.

**Agotamiento y errores:** modificar proveedor real sólo forzando hm=1.99; next(2026-11-01T00:00:00Z) devuelve oportunidad null y límite 2026-11-08T00:00:00Z. position que lanza “provider unavailable” debe hacer fallar next, nunca producir ausencia.

**Odeh fuera de ámbito:** BA fechas 2026-11-17 y 2026-11-20 → null. Polo (89°,0°,0 m,UTC), 2026-06-16 → null por eventos inexistentes.

**Hemisferios:** BA; (51.4779°,0°,0 m,Europe/London); (−33.8688°,151.2093°,50 m,Australia/Sydney); (−0.1807°,−78.4678°,2850 m,America/Guayaquil). Por lugar, desde 20/11/2026 00:00 local, 24 muestras separadas por 3600 s: márgenes finitos, cielo>0, alguna visible y todas las visibles con hm>=2.

**Integración:** BA 2026-11-09 01:00 local → NOT_THIS_PASS; 2026-11-10 00:30 → DUSK; 2026-11-24 12:00 → nota null. BA 2026-11-10 19:33 → VISIBLE_EXPERIMENTADOS; nextChange posterior y antes de 19:40, evaluate(nextChange) VISIBLE. Pacífico 2026-11-10T05:47:00Z → “Visible ahora” con “Observadores experimentados”.

**Presentación por zona:** t=2026-11-10T03:30:00Z, coordenadas BA → “Hoy, alrededor de las 19:30”, secundario experimentados. Cambiar sólo zona a Asia/Tokyo conservando t/coordenadas → “Mañana, alrededor de las 07:30”; startInclusive absoluto coincide en esta prueba. No afirmar invariancia general del diagnóstico Odeh al cambiar zona: su fecha civil puede cambiar.

**Caché/cancelación:** repetir mismos datos no añade posiciones; cambiar 1 s, 86400 s, latitud a −35 o zona a UTC sí. Cancelación se propaga incluso en acierto de caché. Cancelar durante carga no publica parciales; siguiente carga completa normalmente.

## 12. Validación y dependencias externas

Verificar por niveles: geometría/efemérides (AR, alturas, distancias, diámetro); fase topocéntrica; luminancias/umbral/margen; eventos/Odeh; ventanas con ancla explícita. Las tolerancias temporales especificadas pertenecen a ensayos originales, no exactitud observacional. No imponer tolerancia universal a otro proveedor ni ajustar coeficientes para compensarlo. Para igualdad de último bit se requieren proveedor y biblioteca matemática compatibles.

No queda una constante o función del **modelo de visibilidad** sin especificar. Dependencias externas deliberadas: position/lunarPhase/dailyEvents del motor PHP y base IANA; sus contratos están detallados. No se inspeccionó el repositorio web en esta tarea: quedan por verificar correspondencia con sus funciones, precisión del proveedor y tzdb. La implementación interna completa de efemérides, Delta-T, precesión/nutación y rotaciones no se reproduce porque corresponde al motor existente. Esta dependencia está identificada y no debe confundirse con una ecuación de contraste omitida.

## 13. Procedencia científica y técnica

Revisados: AGENTS.md, README.md, docs/visibilidad-lunar.md, documentación Inicio; MoonVisibilityService, MoonVisibilityContrast, LunarCrescentReference, Astronomy, spatialSeparationDegrees, AstronomyEngine, EquatorialFromGeocentric y secciones del proveedor de unidades/atmósfera/eventos; HomeMoonVisibilitySource/HomeMoonVisibilityText; pruebas MoonVisibilityTest y HomeMoonVisibilityTest. Resultados tomados del registro anterior de once pruebas independientes correctas. No se modifican código ni documentación original.

Fuentes primarias ya documentadas en Android, incluidas para trazabilidad; no requieren nueva consulta para implementar lo anterior:

- Schaefer (1988), Visibility of the lunar crescent, QJRAS 29,511–523: enfoque físico y límites de forma/fotometría. https://bruneiastronomy.org/web/wp-content/uploads/2019/05/Visibility_of_Lunar_Crescent_Schaefer.pdf
- Schaefer (1991), Glare and celestial visibility, PASP 103,645–660: fondo nocturno y contraste. https://adsabs.harvard.edu/pdf/1991PASP..103..645S
- Schaefer (1998), VISLIMIT.BAS, Sky & Telescope: ecuaciones V de cielo, masa de aire y magnitud lunar. https://skyandtelescope.org/wp-content/uploads/vislimit.bas
- Crumey (2014), Human contrast threshold and astronomical visibility, MNRAS 442,2600–2619: ecuaciones 25/28 y 39/40, adaptación continua de q de 42–44, §1.6.3 formas y §3.1 factor de campo. https://arxiv.org/html/1405.4209v1
- Odeh (2004/2006), New criterion for lunar crescent visibility, Experimental Astronomy 18,39–64, DOI 10.1007/s10686-005-9002-5. https://astronomycenter.net/pdf/2006_cri.pdf

El modelo implementa ecuaciones sin código de esas publicaciones ni dependencia de sus servicios. Astronomy Engine es proveedor separado con fuente fijada y licencia propia.
