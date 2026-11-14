package com.aquellaslunas.app.design

import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.layout.*
import androidx.compose.material3.*
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.setValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.semantics.*
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp

/** Opt-in data hierarchy: screens that have not migrated keep their existing typography. */
object DetailStyle {
    val gap=6.dp
    val padding=10.dp
    val title @Composable get()=MaterialTheme.typography.titleMedium.copy(fontWeight=FontWeight.SemiBold)
    val value @Composable get()=MaterialTheme.typography.bodyMedium.copy(fontSize=14.sp,lineHeight=20.sp)
    val metric @Composable get()=MaterialTheme.typography.titleMedium.copy(fontSize=18.sp,lineHeight=24.sp,fontWeight=FontWeight.SemiBold)
    val label @Composable get()=MaterialTheme.typography.labelMedium.copy(fontSize=12.sp,lineHeight=16.sp,fontWeight=FontWeight.Medium)
    val section @Composable get()=label.copy(fontSize=13.sp,lineHeight=18.sp)
    val note @Composable get()=MaterialTheme.typography.bodySmall.copy(fontSize=11.sp,lineHeight=15.sp,fontWeight=FontWeight.Normal)
    val border @Composable get()=BorderStroke(1.dp,MaterialTheme.colorScheme.outlineVariant)
}

@Composable fun DetailField(label:String,value:String,modifier:Modifier=Modifier,emphasized:Boolean=false) {
    Column(modifier.semantics(mergeDescendants=true){},verticalArrangement=Arrangement.spacedBy(2.dp)) {
        Text(label,style=DetailStyle.label,color=MaterialTheme.colorScheme.onSurfaceVariant)
        Text(value,style=if(emphasized)DetailStyle.metric else DetailStyle.value,color=MaterialTheme.colorScheme.onSurface)
    }
}

/** Related values share a grid, without a separate card for every number. No ellipsis. */
@Composable fun DetailMetrics(items:List<Pair<String,String>>,emphasized:Boolean=false) {
    val scale=LocalDensity.current.fontScale
    BoxWithConstraints(Modifier.fillMaxWidth()) {
        val columns=if(maxWidth.value>=280*scale)2 else 1
        Column(verticalArrangement=Arrangement.spacedBy(DetailStyle.gap)) {
            items.chunked(columns).forEach {row->
                Row(Modifier.fillMaxWidth(),horizontalArrangement=Arrangement.spacedBy(12.dp)) {
                    row.forEach {(label,value)->DetailField(label,value,Modifier.weight(1f),emphasized)}
                    repeat(columns-row.size){Spacer(Modifier.weight(1f))}
                }
            }
        }
    }
}

@Composable fun DetailSection(title:String,content:@Composable ColumnScope.()->Unit) {
    Column(Modifier.fillMaxWidth(),verticalArrangement=Arrangement.spacedBy(DetailStyle.gap)) {
        Text(title,Modifier.semantics{heading()},style=DetailStyle.section,color=MaterialTheme.colorScheme.onSurfaceVariant)
        content()
    }
}

@Composable fun DetailColumns(first:@Composable ()->Unit,second:@Composable ()->Unit) {
    val scale=LocalDensity.current.fontScale
    BoxWithConstraints(Modifier.fillMaxWidth()) {
        if(maxWidth.value<280*scale)Column(verticalArrangement=Arrangement.spacedBy(10.dp)){first();second()}
        else Row(horizontalArrangement=Arrangement.spacedBy(12.dp)) {
            Column(Modifier.weight(1f)){first()}
            Column(Modifier.weight(1f)){second()}
        }
    }
}

data class DetailMoment(val label:String,val value:String,val highlighted:Boolean=false)

/** The supplied sequence keeps its scientific order; this component never sorts formatted hours. */
@Composable fun DetailTimeline(moments:List<DetailMoment>) {
    Column(verticalArrangement=Arrangement.spacedBy(4.dp)) {
        moments.forEach {moment->
            Row(Modifier.fillMaxWidth().semantics(mergeDescendants=true){},verticalAlignment=Alignment.Top,
                horizontalArrangement=Arrangement.spacedBy(8.dp)) {
                Text(if(moment.highlighted)"◆" else "·",style=DetailStyle.value,color=MaterialTheme.colorScheme.primary)
                DetailField(moment.label,moment.value,Modifier.weight(1f))
            }
        }
    }
}

@Composable fun DetailNote(text:String) {
    Text(text,style=DetailStyle.note,color=MaterialTheme.colorScheme.onSurfaceVariant)
}

/** Only additional content belongs here. Identity, principal values and images stay in summary. */
@Composable fun CardDetails(expanded:Boolean,actions:@Composable ()->Unit,content:@Composable ColumnScope.()->Unit) {
    actions()
    if(expanded) {
        HorizontalDivider(color=MaterialTheme.colorScheme.outlineVariant)
        Column(Modifier.padding(top=DetailStyle.gap),verticalArrangement=Arrangement.spacedBy(10.dp),content=content)
    }
}

@Composable fun ExpandableDetail(expanded:Boolean,onExpandedChange:(Boolean)->Unit,
    description:String,actions:@Composable ()->Unit={},content:@Composable ColumnScope.()->Unit) {
    CardDetails(expanded,actions={
        CardActions {actions();CardActionButton(CardAction.DETAILS,{onExpandedChange(!expanded)},expanded=expanded,
            description="${if(expanded)"Ocultar" else "Ver"} detalles de $description")}
    },content=content)
}

@Composable fun DetailHelp(notes:List<String>,title:String="Detalles y criterios") {
    if(notes.isEmpty())return
    var opened by rememberSaveable(notes){mutableStateOf(false)}
    CardDetails(opened,actions={CardActions {CardActionButton(CardAction.DETAILS,{opened=!opened},expanded=opened,description=title)}}) {
        notes.distinct().forEach {DetailNote(it)}
    }
}
