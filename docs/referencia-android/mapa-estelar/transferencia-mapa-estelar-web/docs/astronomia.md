# Núcleo astronómico local

Este nombre se conserva porque el README y documentos históricos lo enlazan. La documentación consolidada y vigente está en [Motor astronómico](motor-astronomico.md). La ejecución y resultados actuales están en [Validación astronómica](validacion-astronomica.md).

El informe inicial fue sustituido porque contenía estados ya superados sobre ubicación, pantallas y renderizado lunar. El historial específico de cada entrega continúa en los demás documentos de `docs/`.


## Contexto de evaluación de objetos — 25/10/2026

ObjectEphemeris.forEvaluation() crea un contexto para una evaluación secuencial. El adaptador propio comparte estados terrestres por Instant exacto con comprobación de TT, en una LRU limitada a 8.192 entradas y sin retener Time mutables. El cálculo nocturno descarta ese contexto al terminar. Los límites temporales se centralizan en CelestialObjectEpochs; Sol y planetas reutilizan el vector geocéntrico corregido al formar posiciones topocéntricas. El proveedor incorporado permanece intacto. Ver [implementación, equivalencia y mediciones por etapa](optimizacion-candidatos-inicio-2026-10-25.md).
