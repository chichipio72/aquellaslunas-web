package com.aquellaslunas.app.starmap

import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.ui.Modifier
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.unit.dp
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext

@Composable internal fun SkyMapSearchDialog(index:SkySearchIndex?,failed:Boolean,retry:()->Unit,status:(SkySearchEntry)->String?,
    dismiss:()->Unit,select:(SkySearchEntry)->Unit) {
    var query by rememberSaveable {mutableStateOf("")}
    val results by produceState<List<SkySearchEntry>>(emptyList(),index,query) {
        value=withContext(Dispatchers.Default) {index?.search(query).orEmpty()}
    }
    AlertDialog(onDismissRequest=dismiss,title={Text("Localizar")},text={Column {
        OutlinedTextField(query,{query=it},Modifier.fillMaxWidth().semantics {contentDescription="Buscar objetos del cielo"},
            singleLine=true,label={Text("Nombre o identificador")},placeholder={Text("Estrella, constelación o planeta")})
        if(failed) {
            Text("No se pudo abrir el buscador.",Modifier.padding(vertical=8.dp))
            TextButton(onClick=retry) {Text("Reintentar")}
        } else if(index==null)Text("Cargando catálogo…",Modifier.padding(vertical=8.dp))
        else if(query.isNotBlank() && results.isEmpty())Text("Sin coincidencias",Modifier.padding(vertical=8.dp))
        LazyColumn(Modifier.fillMaxWidth().heightIn(max=320.dp)) {
            items(results,key={it.key}) {entry->
                Column(Modifier.fillMaxWidth().clickable {select(entry)}.padding(vertical=10.dp,horizontal=4.dp)) {
                    Text(entry.title,style=MaterialTheme.typography.titleSmall)
                    val type=if(entry.kind!=SkySearchKind.BODY)entry.kind.label else when(entry.bodyId) {"sun"->"Sol";"moon"->"Luna";else->"Planeta"}
                    Text(listOfNotNull(type,status(entry)).joinToString(" · "),style=MaterialTheme.typography.bodySmall,
                        color=MaterialTheme.colorScheme.onSurfaceVariant)
                }
            }
        }
        if(results.size==40)Text("Primeras 40 coincidencias. Afiná la búsqueda.",style=MaterialTheme.typography.labelSmall)
    }},confirmButton={TextButton(onClick=dismiss) {Text("Cerrar")}})
}
