package com.aquellaslunas.app.design

import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.rotate
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.platform.LocalConfiguration
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import java.time.*
import java.time.format.DateTimeFormatter
import java.util.Locale

@Composable fun TemporalMetricCard(label:String,value:String,note:String?=null,modifier:Modifier=Modifier) {
    Surface(modifier,shape=MaterialTheme.shapes.medium,color=MaterialTheme.colorScheme.surfaceVariant.copy(alpha=.4f)) {
        Column(Modifier.padding(horizontal=10.dp,vertical=6.dp),verticalArrangement=Arrangement.spacedBy(2.dp)) {
            Text(label,style=DetailStyle.label,color=MaterialTheme.colorScheme.onSurfaceVariant)
            Text(value,style=MaterialTheme.typography.titleLarge)
            note?.let {Text(it,style=DetailStyle.note,color=MaterialTheme.colorScheme.onSurfaceVariant)}
        }
    }
}

/** Visible tactile affordance, shared by day, instant and range selectors. */
@Composable fun TemporalDateControl(value:String,onClick:()->Unit,modifier:Modifier=Modifier,
    description:String="Elegir fecha",enabled:Boolean=true) {
    OutlinedButton(onClick,modifier.fillMaxWidth().heightIn(min=48.dp).semantics {contentDescription=description},
        enabled=enabled,shape=MaterialTheme.shapes.small,
        border=BorderStroke(1.dp,MaterialTheme.colorScheme.outlineVariant),
        colors=ButtonDefaults.outlinedButtonColors(containerColor=MaterialTheme.colorScheme.surfaceVariant.copy(alpha=.35f)),
        contentPadding=PaddingValues(horizontal=8.dp,vertical=4.dp)) {
        Text(value,Modifier.weight(1f),style=DetailStyle.label)
        Text("▾",style=DetailStyle.label)
    }
}

/** Callbacks remain owned by each screen: this component never chooses a time zone or computes dates. */
@Composable fun DayTimeNavigation(value:String,choose:()->Unit,currentLabel:String,current:()->Unit,
    modifier:Modifier=Modifier,previous:(()->Unit)?=null,next:(()->Unit)?=null,
    previousEnabled:Boolean=true,nextEnabled:Boolean=true,enabled:Boolean=true,
    dateDescription:String="Elegir fecha",previousDescription:String="Día anterior",nextDescription:String="Día siguiente") {
    Row(modifier.fillMaxWidth(),verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(4.dp)) {
        previous?.let {IconButton(it,Modifier.size(48.dp).semantics {contentDescription=previousDescription},enabled=enabled && previousEnabled) {NavigationSymbol(Symbol.BACK)}}
        TemporalDateControl(value,choose,Modifier.weight(1f),dateDescription,enabled)
        LunasTextButton(current,Modifier.widthIn(max=88.dp).heightIn(min=48.dp),enabled=enabled) {
            Text(currentLabel,style=DetailStyle.label)
        }
        next?.let {IconButton(it,Modifier.size(48.dp).semantics {contentDescription=nextDescription},enabled=enabled && nextEnabled) {Box(Modifier.rotate(180f)){NavigationSymbol(Symbol.BACK)}}}
    }
}

/** A fixed range (calendar) is displayed read-only; editable periods keep their screen's validation. */
@Composable fun DateRangeControls(value:String,choose:()->Unit,days:String,apply:()->Unit,
    modifier:Modifier=Modifier,onDays:((String)->Unit)?=null,validDays:Boolean=true,enabled:Boolean=true,
    applyEnabled:Boolean=enabled,dateAction:(@Composable ()->Unit)?=null,extra:@Composable RowScope.()->Unit={}) {
    val dateControl:@Composable (Modifier)->Unit={m->
        if(dateAction==null)TemporalDateControl(value,choose,m,"Fecha inicial del rango",enabled)
        else Row(m,verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(4.dp)) {
            TemporalDateControl(value,choose,Modifier.weight(1f),"Fecha inicial del rango",enabled)
            dateAction()
        }
    }
    val period:@Composable RowScope.()->Unit={
        Surface(Modifier.width(76.dp).heightIn(min=48.dp),shape=MaterialTheme.shapes.small,
            color=MaterialTheme.colorScheme.surfaceVariant.copy(alpha=.35f),
            border=BorderStroke(1.dp,if(validDays)MaterialTheme.colorScheme.outlineVariant else MaterialTheme.colorScheme.error)) {
            Row(Modifier.padding(horizontal=8.dp,vertical=6.dp),verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(4.dp)) {
                Text("Días",style=DetailStyle.note,color=MaterialTheme.colorScheme.onSurfaceVariant)
                if(onDays==null)Text(days,style=DetailStyle.label)
                else BasicTextField(days,onDays,Modifier.weight(1f).semantics {contentDescription="Cantidad de días, entre 1 y 366"},
                    enabled=enabled,singleLine=true,keyboardOptions=KeyboardOptions(keyboardType=KeyboardType.Number),
                    textStyle=DetailStyle.label.copy(color=MaterialTheme.colorScheme.onSurface),
                    cursorBrush=androidx.compose.ui.graphics.SolidColor(MaterialTheme.colorScheme.primary))
            }
        }
        FilledTonalButton(apply,Modifier.heightIn(min=48.dp),enabled=applyEnabled,
            shape=MaterialTheme.shapes.small,contentPadding=PaddingValues(horizontal=10.dp,vertical=4.dp)) {Text("Ver",style=DetailStyle.label)}
        extra()
    }
    BoxWithConstraints(modifier.fillMaxWidth()) {
        if(maxWidth<(if(dateAction==null)340.dp else 380.dp) || LocalDensity.current.fontScale>1.3f)Column(verticalArrangement=Arrangement.spacedBy(4.dp)) {
            dateControl(Modifier.fillMaxWidth())
            Row(Modifier.fillMaxWidth(),verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(6.dp),content=period)
        } else Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(6.dp)) {
            dateControl(Modifier.weight(1f))
            period()
        }
    }
}

/** Material calendar with optional localized manual input; values are UTC calendar dates, not observer instants. */
@OptIn(ExperimentalMaterial3Api::class)
@Composable fun CalendarDateDialog(initial:LocalDate,min:LocalDate,max:LocalDate,dismiss:()->Unit,select:(LocalDate)->Unit) {
    val context=LocalContext.current
    val device=LocalConfiguration.current
    val configuration=remember(device) {android.content.res.Configuration(device).apply {setLocale(Locale.forLanguageTag("es-AR"))}}
    val localized=remember(context,configuration) {context.createConfigurationContext(configuration)}
    CompositionLocalProvider(LocalContext provides localized,LocalConfiguration provides configuration) {
    val selectable=remember(min,max) {object:SelectableDates {
        override fun isSelectableYear(year:Int)=year in min.year..max.year
        override fun isSelectableDate(utcTimeMillis:Long)=Instant.ofEpochMilli(utcTimeMillis).atZone(ZoneOffset.UTC).toLocalDate() in min..max
    }}
    val picker=rememberDatePickerState(initialSelectedDateMillis=initial.coerceIn(min,max).atStartOfDay(ZoneOffset.UTC).toInstant().toEpochMilli(),
        yearRange=min.year..max.year,selectableDates=selectable)
    DatePickerDialog(onDismissRequest=dismiss,confirmButton={LunasTextButton({
        picker.selectedDateMillis?.let {select(Instant.ofEpochMilli(it).atZone(ZoneOffset.UTC).toLocalDate())}
    },enabled=picker.selectedDateMillis!=null){Text("Aplicar")}},dismissButton={LunasTextButton(dismiss){Text("Cancelar")}}) {
        // Android's dialog window supplies its own configuration; localize its content too.
        CompositionLocalProvider(LocalContext provides localized,LocalConfiguration provides configuration) {
        DatePicker(picker,title={Text("Elegir fecha",Modifier.padding(start=24.dp,top=16.dp),style=MaterialTheme.typography.titleMedium)})
        }
    }
    }
}

/** Local date/time editing preserves each consumer's existing handling of DST gaps and ambiguities. */
@Composable fun LocalMomentDialog(initial:LocalDateTime,min:LocalDate,max:LocalDate,dismiss:()->Unit,select:(LocalDateTime)->String?) {
    var dateText by rememberSaveable {mutableStateOf(initial.toLocalDate().toString())}
    var timeText by rememberSaveable {mutableStateOf(initial.toLocalTime().withSecond(0).withNano(0).toString())}
    var calendar by rememberSaveable {mutableStateOf(false)}
    var error by rememberSaveable {mutableStateOf<String?>(null)}
    val date=LocalDate.parse(dateText)
    val time=LocalTime.parse(timeText)
    val chooseTime=eventTimePicker(time){timeText=it.toString();error=null}
    AlertDialog(onDismissRequest=dismiss,title={Text("Fecha y hora")},text={Column(verticalArrangement=Arrangement.spacedBy(8.dp)) {
        TemporalDateControl(date.format(DateTimeFormatter.ofPattern("d MMM yyyy",Locale.forLanguageTag("es-AR"))),{calendar=true})
        TemporalDateControl(time.format(DateTimeFormatter.ofPattern("HH:mm")),chooseTime,description="Elegir hora")
        error?.let {Text(it,color=MaterialTheme.colorScheme.error,style=DetailStyle.note)}
    }},confirmButton={LunasTextButton({error=select(LocalDateTime.of(date,time))}){Text("Aplicar")}},dismissButton={LunasTextButton(dismiss){Text("Cancelar")}})
    if(calendar)CalendarDateDialog(date,min,max,{calendar=false}) {dateText=it.toString();calendar=false;error=null}
}
