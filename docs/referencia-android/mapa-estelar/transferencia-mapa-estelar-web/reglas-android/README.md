# Aquellas Lunas — Android

Aplicación nativa en Kotlin y Jetpack Compose, con núcleo astronómico local y funcionamiento offline-first.

Versión preparada para prueba cerrada: **0.2.2** (código **5**). Incluye tres widgets,
render lunar GPU offscreen con alternativa CPU, servicios públicos del hosting,
meteorología directa/proxy, avisos de Inicio y conversaciones anónimas.
Incluye además tarjetas compartidas de acontecimientos, próxima visibilidad lunar
y acceso educativo por temas desde los eventos, con catálogo editorial v2 local.
Artefacto firmado, numeración y límites de validación:
[Distribución Android](docs/release-android.md).

Este README reúne los objetivos del producto, sus criterios de desarrollo y el estado de implementación. Las capacidades previstas se distinguen de las que ya existen.

Los criterios de público, comunicación y desarrollo consolidados aquí el **24 de octubre de 2026** son la referencia única para esos temas y prevalecen sobre definiciones anteriores contradictorias en la documentación o en la referencia web. Las decisiones científicas, visuales y arquitectónicas compatibles siguen vigentes. Los documentos de pantalla y los informes fechados conservan el registro de implementaciones y comprobaciones anteriores; no convierten su contenido histórico en requisitos para cada cambio futuro.

## Índice

- [Objetivo del proyecto](#objetivo-del-proyecto)
- [La web como referencia principal](#la-web-como-referencia-principal)
- [Principio fundamental: offline-first](#principio-fundamental-offline-first)
- [Alcance funcional](#alcance-funcional)
- [Estado de implementación](#estado-de-implementación)
- [Arquitectura y tecnologías](#arquitectura-y-tecnologías)
- [Exactitud científica](#exactitud-científica)
- [Interfaz y experiencia de usuario](#interfaz-y-experiencia-de-usuario)
- [Desarrollo y herramientas](#desarrollo-y-herramientas)
- [Documentación del proyecto](#documentación-del-proyecto)
- [Principios de evolución](#principios-de-evolución)

## Objetivo del proyecto

Desarrollar una aplicación nativa para Android que reproduzca, en la mayor medida posible, las funcionalidades del sitio web **Aquellas Lunas**, aprovechando las capacidades propias de los dispositivos móviles.

El objetivo no es crear una versión reducida del sitio ni una aplicación que simplemente lo muestre mediante un navegador integrado.

Queremos construir una aplicación astronómica completa, con una experiencia adaptada a Android, que conserve el contenido científico, las herramientas de exploración y las funcionalidades observacionales de la web.

Las principales diferencias respecto del sitio serán:

- Funcionamiento offline para los cálculos y herramientas astronómicas fundamentales.
- Integración con las capacidades de Android.
- Widgets para la pantalla de inicio del dispositivo.
- Posibilidad de utilizar una representación realista de la Luna como fondo de pantalla.
- Notificaciones y funcionalidades asociadas a la ubicación del observador.

La aplicación será un proyecto independiente de la web, aunque compartirá sus criterios científicos, recursos y objetivos.

### Público y filosofía

Aquellas Lunas es una aplicación de divulgación y consulta astronómica para el público general, sin necesidad de conocimientos previos de astronomía. La experiencia debe ser amigable, intuitiva, sencilla y libre de información innecesaria.

La prioridad es que cualquier persona comprenda lo que está viendo. La complejidad científica pertenece a los cálculos y a su documentación; exhibirla no es un objetivo de la interfaz. Los resultados conservan su precisión científica y se presentan de acuerdo con las necesidades del público.

## La web como referencia principal

**La implementación existente del sitio web Aquellas Lunas es la referencia funcional y visual, dentro del alcance solicitado y de los criterios vigentes de este README.**

Esto incluye:

- **Diseño y layout:** distribución de elementos, navegación, estilos y organización de la información.
- **Funcionalidades:** comportamiento, interacciones, opciones y reglas de funcionamiento.
- **Datos y contenidos:** información presentada, catálogos, definiciones y criterios utilizados.
- **Cálculos astronómicos:** algoritmos, convenciones y resultados de la implementación existente.

El objetivo es reproducir la experiencia de la web, adaptándola cuando sea necesario a las características y posibilidades de Android.

Las diferencias deberán responder a decisiones deliberadas, no a interpretaciones arbitrarias de la implementación original.

La web es la **referencia funcional y visual**, pero no una autoridad científica absoluta. Los cálculos podrán implementarse mediante otros algoritmos siempre que sus resultados sean correctos y estén debidamente validados.

Cuando Codex tenga dudas, deberá consultar el código fuente de la web antes de inventar comportamientos o tomar decisiones que puedan producir diferencias innecesarias.

### Acceso al código fuente de la web

El código fuente original de Aquellas Lunas se encuentra en la mini PC Linux.

Desde Windows se accede mediante SSH:

```bash
ssh mini
```

Directorio raíz del proyecto web:

```text
/srv/proyectos/astronomia/web/
```

Codex puede consultar este directorio para analizar las implementaciones existentes, incluyendo diseño, HTML, CSS, JavaScript, PHP, algoritmos astronómicos, catálogos y pruebas.

**El acceso es exclusivamente de lectura.** No debe modificar archivos, ejecutar despliegues ni realizar cambios en el proyecto web sin autorización explícita.

Ante dudas funcionales, visuales o de contenido, debe consultar primero esta implementación, que constituye la referencia principal para desarrollar su equivalente Android.

## Principio fundamental: offline-first

La aplicación y la web pública no dependen operativamente de la mini PC. Android
consulta configuración y avisos públicos del hosting de forma asíncrona y conserva
los últimos documentos válidos; la meteorología mantiene consulta directa como
Plan A y proxy como Plan B. Contratos, seguridad, límites y evidencias de esta etapa:
[Servicios públicos Android](docs/servicios-publicos-android.md).

La aplicación debe poder utilizarse en lugares sin cobertura móvil ni conexión Wi-Fi.

Esto es especialmente importante porque algunos de los mejores lugares para observar el cielo se encuentran alejados de las ciudades y de las redes de comunicaciones.

Por lo tanto, **la conectividad no debe ser necesaria para calcular el cielo**.

El motor astronómico deberá funcionar localmente y permitir, entre otras cosas:

- Obtener las posiciones del Sol y la Luna.
- Calcular horarios de salida, puesta y crepúsculos.
- Determinar fases lunares, iluminación, libración y orientación.
- Calcular eventos astronómicos.
- Consultar fechas pasadas o futuras.
- Trabajar con la ubicación actual o con coordenadas elegidas manualmente.

Estos cálculos no dependerán de las API ni de los servidores de Aquellas Lunas.

### Conectividad y actualizaciones

La aplicación podrá conectarse a Internet para obtener información que no sea posible calcular localmente o que requiera datos actualizados.

Por ejemplo:

- Elementos orbitales de satélites.
- Información meteorológica.
- Actualizaciones de determinados catálogos.
- Otros contenidos externos que se incorporen en el futuro.

Se prevé intentar estas actualizaciones aproximadamente dos veces por día, cuando exista conectividad.

La falta de conexión nunca deberá impedir utilizar las funciones astronómicas locales.

Los datos externos almacenados deberán conservar su fecha de actualización y, cuando corresponda, indicar su antigüedad o caducidad.

## Alcance funcional

La intención es alcanzar una cobertura funcional muy próxima a la del sitio web Aquellas Lunas.

No se establece como requisito reproducir literalmente todas sus pantallas ni conservar idéntica navegación.

Cada funcionalidad podrá adaptarse a las características de Android, manteniendo su finalidad y contenido.

### Funcionalidades astronómicas

El alcance incluye progresivamente las herramientas de la web que resulten apropiadas para el teléfono, entre ellas:

- Información del cielo actual y de la noche.
- Calendarios solares y lunares.
- Fases, libración y orientación lunar.
- Representación realista e interactiva de la Luna.
- Información solar y lunar para el observador.
- Eclipses y otros eventos astronómicos.
- Herramientas de observación y exploración.

El inventario definitivo de secciones y su estado de implementación se mantendrá en la documentación funcional del proyecto.

### Funcionalidades nativas de Android

Además de reproducir las funciones de la web, queremos incorporar:

**Widgets**

Componentes configurables para la pantalla de inicio de Android, capaces de mostrar información astronómica actualizada sin abrir la aplicación.

**Fondo lunar dinámico**

Un fondo de pantalla que represente la apariencia de la Luna para el instante y la ubicación del observador, considerando fase, iluminación, libración y orientación.

Deberá evitar actualizaciones innecesarias y minimizar el consumo de batería.

**Ubicación**

Utilización de la ubicación del dispositivo, sin depender de Internet cuando sea posible obtener las coordenadas mediante GNSS.

También deberá permitirse la selección manual de coordenadas.

**Notificaciones**

Avisos configurables relacionados con fenómenos astronómicos relevantes para el observador.

## Estado de implementación

El estado detallado se documenta a partir del código fuente existente y de las pruebas realizadas.

Resumen general al 19 de octubre de 2026:

- El entorno de desarrollo Android está configurado y operativo.
- Existe un núcleo astronómico Kotlin local y modular.
- Se utiliza Astronomy Engine 2.1.19.
- Se han implementado cálculos solares y lunares, fases, horarios y geometría lunar.
- Se han realizado validaciones con referencias astronómicas independientes.
- La aplicación ya dispone de varias pantallas nativas.
- Se ha comprobado la compilación y ejecución en el emulador.

### Pantallas y funciones disponibles

Navegación actualizada el 24/10/2026: el Planificador geográfico se encuentra en
Explorar, antes de Fotografía. Los enlaces internos conservan su origen mediante
un retorno compartido; los detalles de Lo próximo se expanden en Inicio.
Contratos y conservación de estado: [Navegación Android](docs/navegacion-android.md).

Los cálculos astronómicos se realizan en el dispositivo. La app solicita Internet para mapas y fuentes externas; la disponibilidad offline depende del tipo de datos (ver Arquitectura).

| Área | Estado actual |
|---|---|
| Inicio | Datos del motor local, Luna texturizada con libración y orientación del observador, y horarios de hoy y mañana. |
| Ubicación y Ajustes | Lugares persistentes, GPS independiente, zona IANA guardada, resolución por hosting y selección manual offline; apariencia, visibilidad y Datos y actualizaciones. |
| Eventos → El cielo hoy | Fecha e instante explorables, recorrido interactivo del Sol y la Luna, horarios, crepúsculos y duración del día/noche. |
| Eventos → El cielo esta noche | Exploración de la noche en curso o próxima, oscuridad astronómica, presencia lunar y tramos oscuros sin Luna sobre el horizonte. |
| Eventos → Calendario | Ventana móvil de 30 días con gráfico de visibilidad lunar, fondo día/civil/noche, detalle fijo y acceso a la fecha elegida en El cielo hoy. |
| Diseño | Temas claro y oscuro. |
| Explorar | [Mapa del cielo](docs/mapa-cielo-android.md) estelar circular offline, Planificador, Fotografía, Luna interactiva, Luna de tu fecha favorita, Contenidos y Trivias. |
| Sobre | Portada y tres lecturas nativas offline; ver [documentación](docs/sobre-android.md). |
| Integraciones | Notificaciones locales y actualización de datos implementadas. Widgets [Luna actual](docs/widget-luna-android.md), [calendario lunar mensual](docs/widget-calendario-lunar-android.md) y [calendario solar y lunar](docs/widget-calendario-solar-lunar-android.md); fondo lunar dinámico pendiente. |

El estado y las limitaciones de cada pantalla se detallan en [Pendientes de interfaz](docs/pendientes-interfaz.md). Los registros históricos de datos DEMO no describen el funcionamiento actual de producción.

Repositorio: [aquellaslunas-android](https://github.com/chichipio72/aquellaslunas-android). La publicación del código no implica una release ni distribución en Play Store.

Este resumen no constituye un inventario exhaustivo ni una certificación de finalización de las funcionalidades.

**El código fuente y la documentación técnica actualizada serán la referencia para determinar el estado real de cada componente.**

## Eventos y catálogo histórico

La semilla Android conserva eventos desde 2000 hasta 2050 y todos los eclipses
históricos de 1900–2050. Un coordinador compartido consulta SQLite, cálculo local o
el catálogo histórico HTTPS del hosting según familia y cobertura. Distingue vacíos
válidos, datos parciales y fallos; los cálculos locales mantienen sus modelos aceptados.
Las consultas históricas sin conexión quedan limitadas a los dominios calculables.
Cobertura, contratos, migración y reversión: [Eventos A/B/C](docs/eventos-planes-abc.md).

## Arquitectura y tecnologías

Tecnologías utilizadas y previstas:

- **Kotlin:** lenguaje de programación.
- **Jetpack Compose:** interfaz nativa.
- **Astronomy Engine:** biblioteca de cálculos astronómicos, complementada con desarrollos propios.
- **Gradle:** compilación y gestión de dependencias.
- **Almacenamiento local:** configuración, datos y recursos necesarios para el funcionamiento offline.
- **WorkManager (previsto, aún no incorporado):** sincronizaciones y tareas periódicas sujetas a las restricciones de Android.

### Motor astronómico

El motor es local, modular e independiente de las pantallas.

Deberá poder utilizarse desde:

- La aplicación principal.
- Los widgets.
- El fondo de pantalla dinámico.
- Otros componentes que se incorporen.

No se pretende traducir automáticamente el motor PHP de la web.

Se aprovecharán los algoritmos, conocimientos, decisiones científicas, recursos y pruebas existentes, utilizando bibliotecas o nuevas implementaciones Kotlin cuando resulte conveniente.

### Independencia de la web

Aquellas Lunas Android no dependerá de que el sitio web esté disponible.

Ambos productos podrán evolucionar independientemente.

No es obligatorio que sus resultados numéricos sean idénticos. Lo importante es que ambos representen correctamente los fenómenos astronómicos dentro de las tolerancias aceptadas.

### Módulos existentes

- `astronomy-core`: interfaz y modelos propios Kotlin/JVM, sin Android ni proveedores.
- `astronomy-engine`: adaptador, eventos por día civil y geometría lunar local.
- `astronomy-vendor`: Astronomy Engine 2.1.19 MIT, fuente original fijada y sin cambios.

La app incorpora los módulos como dependencias. Su interfaz pública es `Astronomy`;
el punto de composición puede crear `AstronomyEngine()` e inyectarlo en futuros
consumidores. No es necesario iniciar una Activity para usarlo.

Contratos, ejemplo, decisiones científicas y validación en
[docs/astronomia.md](docs/astronomia.md).

## Exactitud científica

La prioridad es ofrecer resultados suficientemente precisos para la observación astronómica y la utilización práctica de las herramientas.

Los criterios establecidos son:

- Priorizar el presente y los próximos años.
- Buscar precisión angular del orden de algunos segundos de arco cuando la magnitud y el modelo lo permitan.
- Admitir diferencias temporales de hasta aproximadamente un minuto en los eventos astronómicos habituales.
- No dedicar esfuerzos desproporcionados a mejorar predicciones de fechas muy lejanas.
- Distinguir los errores de cálculo de las incertidumbres físicas, por ejemplo las asociadas con la refracción atmosférica.

### Validación

Los algoritmos deberán contrastarse con fuentes astronómicas independientes, como JPL Horizons y efemérides de referencia.

El motor PHP de Aquellas Lunas podrá utilizarse como referencia adicional, pero no será considerado una fuente de verdad absoluta.

Se prevé un modo diagnóstico que permita consultar las API de la web, comparar resultados y analizar discrepancias.

Este modo no debe intervenir en los cálculos normales ni requerirse para que la aplicación funcione.

No se aplicarán correcciones automáticas simplemente para forzar coincidencias entre ambas implementaciones.

## Interfaz y experiencia de usuario

El contrato vigente de Inicio → Lo próximo y Eventos → Eventos lunares está en
[Tarjetas de acontecimientos](docs/contrato-tarjetas-acontecimientos.md). Define
estructura, matriz por familia, horarios y elegibilidad; prevalece sobre sus
descripciones históricas. Los cambios deliberados deben actualizar contrato,
componentes y pruebas juntos.

La aplicación debe mantener una identidad visual coherente con Aquellas Lunas, pero aprovechar las convenciones y posibilidades de Android.

Criterios:

- Interfaz nativa adaptada a teléfonos y tabletas.
- Diseño coherente entre pantallas.
- Componentes y estilos centralizados para facilitar modificaciones futuras.
- Compatibilidad con modo oscuro.
- Navegación táctil y gestos cuando aporten utilidad.
- Accesibilidad y adaptación a diferentes tamaños de pantalla.
- Prioridad a representaciones visuales e interactivas cuando correspondan.

El diseño visual no se considera definitivo. La arquitectura deberá facilitar cambios de apariencia sin tener que reescribir las funcionalidades.

Podrán reutilizarse componentes visuales de la web cuando exista una justificación técnica, pero no se adoptará una interfaz web como solución general.

### Información principal y detalles secundarios

El formato superior utiliza navegación por índices por defecto. El encabezado global permanece fijo con marca, lema y ubicación. Debajo, una barra compartida con flecha Atrás y nombre de pantalla constituye el título principal; el contenido no repite título, ubicación ni copetes ornamentales. Las subpáginas editoriales utilizan la misma barra con su propio título y retorno. Inicio conserva su presentación. Las preferencias explícitas de navegación ya guardadas se respetan.

La vista principal usa lenguaje cotidiano, conceptos comprensibles e información observacional concreta: qué se puede observar, cuándo y hacia dónde mirar. Evitar tecnicismos, explicaciones metodológicas y acumulación de datos que no ayuden a comprender el resultado. No hace falta explicar allí las definiciones científicas que sustentan cada cálculo.

La información técnica útil para usuarios avanzados se ofrece en secciones expandibles o detalles secundarios. Atenuar una nota o reducir su tipografía no justifica mantener metodología innecesaria en el resumen. La documentación técnica conserva algoritmos, convenciones, incertidumbres y criterios de cálculo sin trasladarlos automáticamente al texto de la aplicación.

Por ejemplo, en lugar de «La ventana coincide con la oscuridad astronómica», mostrar una descripción sustentada en el resultado real, como «Estará visible al comenzar la noche hasta las HH, cuando se pondrá por el oeste». No explicar en la vista principal qué es la oscuridad astronómica ni introducir distinciones técnicas que no aporten información práctica. El ejemplo es una pauta de redacción: no autoriza a inventar horarios, direcciones ni circunstancias de observación.

### Posiciones de los astros

En las vistas principales, expresar las direcciones mediante **N, S, E, O, NE, NO, SE y SO**. Describir las alturas con expresiones intuitivas, según corresponda: «En el horizonte», «Bajo», «A media altura», «Alto», «Muy alto» o «Prácticamente encima nuestro».

Estas expresiones son aproximaciones descriptivas cotidianas, no categorías científicas estrictas. No establecer ni mostrar umbrales matemáticos para justificarlas al usuario, ni introducir discusiones sobre sus límites exactos. Reservar acimut, altura angular y otros valores en grados para los detalles técnicos. Esto no modifica las magnitudes ni convenciones del motor astronómico.

### Mensajes y estados visibles

Los mensajes hablan de lo que la persona puede hacer, observar o comprender. Nunca mostrar información sobre conversaciones de desarrollo, dificultades de implementación, estrategias para resolverlas ni decisiones internas de arquitectura. Esos contenidos pertenecen a la documentación de desarrollo, no a la interfaz, ni siquiera dentro de un detalle para usuarios avanzados.

No mostrar advertencias preventivas sobre fallas hipotéticas o que no se estén produciendo. Una dependencia de conectividad, proveedores o datos externos no requiere por sí misma un aviso permanente. Mostrar un mensaje apropiado únicamente cuando exista un problema real que afecte el funcionamiento, explicando su efecto práctico y, cuando corresponda, la acción disponible.

Conservar la diferencia entre ausencia de un fenómeno, falta de datos y un error real; no inventar resultados, ceros ni ausencia de acontecimientos para cubrir una falla. Las fuentes y atribuciones pertinentes conservan su lugar sin convertirse en explicaciones internas o avisos innecesarios.

## Desarrollo y herramientas

El desarrollo se realizará íntegramente en una PC Windows.

Herramientas principales:

- Android Studio.
- VS Code.
- Codex.
- Emulador Android y dispositivos físicos para pruebas.

### Distribución del trabajo

**ChatGPT**

Definición del producto, discusión de arquitectura, decisiones funcionales, revisión de resultados y planificación de las siguientes etapas.

**Codex**

Implementación del código, pruebas automatizadas, compilación, corrección de errores y mantenimiento de la documentación técnica.

**Work**

Preparación del entorno, investigaciones y tareas autónomas puntuales.

### Carpeta de trabajo

La única carpeta del proyecto es `G:\Programacion\AquellasLunasApp`. Abrir esta misma carpeta en Android Studio o VS Code.

### Alcance y validación proporcional

- Implementar estrictamente lo solicitado. No agregar funcionalidades ni decisiones de producto no definidas.
- Si falta una definición funcional o visual relevante, consultar antes de decidirla; un requisito incompleto no autoriza una solución arbitraria.
- Para cambios de implementación, verificar que el proyecto compile y realizar una comprobación funcional básica de lo modificado.
- No ejecutar grandes baterías de pruebas por cambios menores ni comprobar sistemáticamente temas claro/oscuro, resoluciones diferentes o múltiples combinaciones de configuración. La compatibilidad del diseño sigue siendo un requisito; no implica repetir una matriz de validación en cada entrega.
- Reservar pruebas adicionales para riesgos específicos importantes, como integridad de datos o exactitud de cálculos científicos, y explicar el riesgo que justifica su alcance. Las instrucciones explícitas de una tarea pueden requerir comprobaciones particulares.
- Al terminar una modificación de interfaz, dejar el emulador abierto en la pantalla modificada para la revisión visual de la persona usuaria.
- Mantener actualizada la documentación afectada, distinguiendo reglas vigentes, comportamiento implementado, propuestas y resultados históricos. Consolidar las reglas generales aquí y referenciarlas desde los documentos especializados, evitando duplicarlas.

Las tareas exclusivamente documentales no requieren compilar, ejecutar pruebas ni abrir o manipular el emulador. Los informes de suites, temas y dispositivos comprobados anteriormente son evidencia de esas entregas, no una lista obligatoria para el trabajo siguiente.

### Compilar y verificar en Windows

Compilación habitual; la comprobación funcional y cualquier prueba adicional se acotan según el [criterio de validación proporcional](#alcance-y-validación-proporcional). Las suites completas de motor/app y Lint no forman parte automática de este comando.

Requisitos: Android SDK 36, Build Tools 35.0.0 y JDK 17 o 21 compatible con Gradle 8.13. El cierre de esta etapa se compiló con JBR 21; el bytecode Java/Kotlin sigue dirigido a 17. No usar JBR 25 con este wrapper.

```powershell
# Apuntar al JDK y SDK instalados en tu equipo.
$env:JAVA_HOME = 'C:\ruta\al\jdk-21'
$env:ANDROID_HOME = 'C:\ruta\al\Android\Sdk'
.\gradlew.bat :app:assembleDebug --console=plain
```

Configurar el mismo JDK en Android Studio. La primera compilación requiere red para descargar Gradle y dependencias. Las siguientes pueden usar `--offline` si ya están almacenadas. `local.properties`, SDK, JDK, APK, cachés y herramientas de `.local-tools` no se versionan. No se requieren credenciales de usuario para los cálculos locales.

## Documentación del proyecto

La generación de APK firmadas, la custodia de la clave definitiva y la validación
del respaldo se describen en [Distribución Android firmada](docs/release-android.md).

Este README constituye la referencia principal para los objetivos y las decisiones generales del producto.

La documentación complementaria deberá cubrir:

- Arquitectura técnica.
- Inventario de capacidades del motor astronómico.
- Algoritmos, entradas, salidas y limitaciones.
- Validaciones y referencias científicas.
- Pantallas y navegación implementadas.
- Integraciones con Android.
- Configuración del entorno y procedimientos de desarrollo.
- Funcionalidades pendientes.

La documentación técnica deberá mantenerse actualizada junto con el código correspondiente.

### Índice de documentos técnicos

| Documento | Contenido |
|---|---|
| [Núcleo astronómico](docs/astronomia.md) | Arquitectura, API, ejemplos, decisiones científicas y limitaciones. |
| [Validación astronómica](docs/validacion-astronomia.md) | Referencias independientes y resultados de validación. |
| [Inicio Android](docs/inicio-android.md) | Presentación, navegación, decisiones y validación inicial. |
| [Contenido: listado y lectura](docs/contenido-listado-android.md) | Búsqueda local, conservación de posición y artículos leídos. |
| [Temas educativos](docs/content-topics-android.md) | Catálogo editorial v2, reglas web y libros de eventos hacia Contenidos filtrados. |
| [Visibilidad lunar](docs/visibilidad-lunar.md) | Modelo local de contraste, oportunidades y límites científicos. |
| [Transferencia del modelo de visibilidad](visibilidad-lunar-transferencia.md) | Especificación técnica para adaptar el cálculo a PHP; paquete generado conservado localmente. |
| [Firebase y privacidad técnica](docs/firebase-android.md) | Integración Release, aislamiento Debug, preferencia conjunta y límites de los SDK. |
| [Servicios públicos Android](docs/servicios-publicos-android.md) | Configuración remota, fallback meteorológico y avisos de Inicio desde el hosting. |
| [Comentarios y sugerencias](docs/comentarios-android.md) | Conversación anónima autenticada, pendientes, consentimiento técnico y notificaciones de respuestas. |
| [Inicio y portada web](docs/inicio-portada-web.md) | Composición actual de Inicio y diferencias con la web. |
| [Ubicación del observador](docs/ubicacion-observador.md) | Persistencia, permisos, zona horaria y pruebas. |
| [El cielo hoy](docs/cielo-hoy-android.md) | Exploración temporal y validación de la implementación inicial. |
| [El cielo esta noche](docs/cielo-noche-android.md) | Definiciones nocturnas, diferencias con la web y pruebas. |
| [Calendario](docs/calendario-android.md) | Ventana temporal de 30 días, visibilidad, caché y validación. |
| [Planificador](docs/planificador-android.md) | Mapa ajustable, ubicación de trabajo y entrada exacta desde acontecimientos. |
| [Fotografía y navegación contextual](docs/fotografia-planificador-android.md) | Encuadre, sensor, visor estable y reglas compartidas de acceso desde eventos. |
| [Renderizador lunar](docs/renderizador-lunar.md) | Fuentes NASA, licencias, pruebas y capturas. |
| [Diseño nocturno](docs/diseno-nocturno.md) | Tema oscuro y comparativas antes/después. |
| [Densidad de El cielo hoy](docs/densidad-cielo-hoy.md) | Comparación web/Android a igual ancho lógico, medidas y capturas. |
| [Pendientes de interfaz](docs/pendientes-interfaz.md) | Rediseño de El cielo hoy, datos reales/DEMO y prioridades. |

Los informes de validación corresponden a las versiones y pruebas indicadas en cada documento; sus recuentos no representan necesariamente el total actual de pruebas.

## Principios de evolución

1. La aplicación debe seguir siendo útil sin Internet.
2. La exactitud astronómica prevalece sobre la coincidencia entre implementaciones.
3. Las funcionalidades deben reutilizar componentes comunes cuando corresponda.
4. El motor astronómico no debe depender de la interfaz.
5. Se prioriza mantener una experiencia coherente, explorable y accesible.
6. Las decisiones técnicas deben facilitar la evolución futura.
7. No se implementarán complejidades innecesarias sin una necesidad concreta.
8. La documentación debe reflejar lo que realmente existe, distinguiéndolo de lo planificado.

### Estado de cierre — 25/10/2026

La navegación permite Pestañas e Índices con retorno contextual compartido; ver [Navegación](docs/navegacion-android.md). Trivia y curiosidades usan catálogo local e historial persistente: [contrato editorial](docs/trivias-android.md). Las actualizaciones manuales independientes de Meteorología, Contenidos e ISS/Tiangong se concentran en [Ajustes](docs/settings-places.md#datos-y-actualizaciones--25102026).

[Arquitectura](docs/arquitectura.md) reúne módulos, dependencias y límites offline. Las atribuciones distribuidas están en `app/src/main/assets/about/fuentes-y-creditos.json`; las licencias científicas y de terceros permanecen junto a los recursos y módulos correspondientes. No se concede aquí una licencia general nueva al código ni a contenidos de terceros.

Compilación debug válida del código de cierre: 25/10/2026, JBR 21. Esta revisión de publicación solo actualiza documentación y revisa archivos, sin repetir pruebas ni recorridos de emulador. La recuperación previa se conserva en `c18aa0a`, etiqueta `antes-rediseño-navegacion`; no se fusiona a main ni se crea release.
