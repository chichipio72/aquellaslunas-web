# Navegación interna del asistente en Android Debug

La compilación móvil **1.1.2-assistant.2 (27)** incorpora 36 acciones internas en la revisión **2026-12-05.2** del catálogo Android. El relevamiento de 75 fichas distingue 9 destinos directos que ya tenían un flujo reutilizable, 18 que requirieron adaptación, 20 que admiten contexto y 28 funcionalidades sin un destino propio. Algunos destinos cubren varias fichas. La clasificación y los parámetros se mantienen juntos en el [catálogo legible](catalogo-funcional-android.md) y el [catálogo JSON](catalogo-funcional-android.json).

El registro local reconoce objetos con `action_id`, `action_version: 1` y `parameters`. El host los traduce a sus rutas y modelos existentes. Un enlace y un artículo usan la misma presentación. Los títulos de funcionalidades se resuelven en Android y los artículos se localizan por ID numérico en el catálogo instalado. No hay rutas de IA, intents exportados nuevos ni apertura de URLs arbitrarias. Se comprueban el nivel y la disponibilidad antes de presentar el enlace y al seleccionarlo. Un valor inválido, un destino oculto o un artículo ausente dejan el texto de orientación disponible.

Las pantallas astronómicas reutilizan la ubicación elegida y su zona civil. La fecha o el instante en la acción tiene prioridad. Cuando un objetivo requiere un instante y la acción lo omite, el mapa y el atlas usan el reloj de la consulta. Si el lugar de una consulta contextual ya no coincide con el lugar activo, el enlace deja de estar disponible. Ajustes despliega una tarjeta y puede enfocar Ubicación automática/manual o una fila de Notificaciones. La acción no guarda configuración ni solicita permisos. Las acciones de descarga, envío, suscripción, colocación de widgets e instalación de Wear quedan en sus flujos habituales.

Atrás vuelve al origen en el mismo host, incluida la conversación en memoria. Las simulaciones compatibles usan su actividad existente y vuelven al asistente al cerrarla. La conversación se conserva durante la navegación y se elimina al elegir Nueva conversación o al terminar el proceso de la app.

## Límites por destino

- Un evento lunar específico requiere UUID publicado en la copia local, un intervalo que lo contenga y el tipo de tarjeta correspondiente. La búsqueda por rango puede usar el coordinador A/B/C habitual. Un eclipse específico requiere además el máximo global UTC exacto. La simulación abre únicamente un UUID incluido en los recursos correspondientes.
- Las fechas son ISO de calendario civil y los instantes son ISO UTC con `Z`. Los destinos aplican su cobertura vigente. El calendario selecciona una fecha dentro de los 30 días de su período. Fecha favorita exige que la hora exista en la zona activa y desambigua horas repetidas con `offset_seconds`.
- Mapa acepta Sol, Luna y los siete planetas como objetos enfocados. Mantiene las restricciones de instrumentos, reproducción y estelas. Los accidentes de la Luna se seleccionan con el ID del atlas. Las herramientas fotográficas usan su propia selección de objetos y conservan equipo y preferencias.
- Las categorías de Notificaciones son `moonrise`, `supermoon_rise`, `conjunction`, `eclipse`, `iss_solar`, `iss_lunar`, `tiangong_solar` y `tiangong_lunar`. En Wear sólo se abre la página del teléfono y su guía, si la detección existente lo permite. Para los widgets se puede orientar hacia sus instrucciones; el launcher administra su colocación.

## Transferencia al backend web

1. Transferir ambos catálogos desde el mismo commit Android siguiendo el procedimiento del catálogo. Indexar el ID de la ficha junto con `navigation.native_actions`; un ID de ficha o de una propuesta común no autoriza una acción.
2. Mantener `android-debug.1` y su selección original de seis acciones para los clientes ya desplegados. Acordar y desplegar una revisión nueva del registro de capacidades antes de que Android la anuncie. La compilación de esta entrega conserva el código 27 y la revisión anterior para mantener la sesión experimental compatible. Por eso, el backend actual todavía no genera las referencias ampliadas.
3. En esa revisión, intersectar las capacidades anunciadas por el cliente con el registro aprobado. Validar ID, versión y parámetros de cada acción con las mismas reglas del catálogo Android. Si faltan datos fiables para un enlace exacto, proponer el listado general cuando corresponda o conservar la orientación textual. No deducir UUID, IDs de catálogo ni instantes a partir de una etiqueta.
4. Conservar `articles` para referencias editoriales del contrato vigente. El cliente los convierte a la misma clase de enlace que `content.open`; el backend debe evitar referenciar dos veces el mismo artículo. El catálogo Android es la fuente de las capacidades de este producto. Los cambios al contrato común se acuerdan entre los dos proyectos.

## Verificación

Las pruebas unitarias ejercitan las 36 acciones del registro, las versiones y parámetros inválidos, los niveles, el contexto civil y la cobertura. La prueba instrumental `assistant-navigation` utiliza respuestas locales que pasan por el decodificador y la UI reales. Comprueba enlaces, foco y selección, Atrás, continuidad del historial y que la configuración y las suscripciones guardadas permanezcan iguales. Sus resultados incluyen los IDs efectivamente recorridos y el nivel del dispositivo. Las pruebas de Wear físico y disponibilidad de datos que no estén instalados siguen sujetas al equipo y al catálogo local.

El Moto G52 en nivel Completo completó 34 consultas simuladas y recorrió 33 acciones distintas. Se verificaron el borrador al volver, la continuación del historial, el foco en Salidas de la Luna y en Localizar del mapa, y la conservación de las preferencias, suscripciones y permisos comprobados. La navegación a Comentarios y las dos entradas de Wear se verificaron en el registro y sus controles de disponibilidad. No formaron parte del recorrido físico.

Con los APK Debug y AndroidTest instalados, el lugar confirmado y el asistente experimental habilitado, ejecutar en el teléfono elegido:

```text
adb -s SERIAL shell am instrument -w -e mode assistant-navigation com.aquellaslunas.app.debug.test/com.aquellaslunas.app.moon.MoonRendererInstrumentation
```

El resultado satisfactorio aparece como `result=PASS`. El simulador de respuestas queda limitado al proceso instrumental y no consulta el backend del asistente ni OpenAI.
