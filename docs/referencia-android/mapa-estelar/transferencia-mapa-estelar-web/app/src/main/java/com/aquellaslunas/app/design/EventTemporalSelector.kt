package com.aquellaslunas.app.design

import android.app.DatePickerDialog
import android.app.TimePickerDialog
import androidx.compose.foundation.layout.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.unit.dp
import com.aquellaslunas.app.planner.PlannerClock
import java.time.*
import java.time.format.DateTimeFormatter
import java.util.Locale

data class TemporalMenuOption(val id:String,val label:String,val value:String)

/** Same compact interaction for different providers. Selecting never applies a planner result. */
@Composable fun EventTemporalSelector(label:String,value:String,options:List<TemporalMenuOption>,
    manualLabel:String,onManual:()->Unit,onSelect:(String)->Unit,modifier:Modifier=Modifier,
    onOpen:()->Unit={},enabled:Boolean=true,loading:Boolean=false,error:String?=null) {
    var open by remember {mutableStateOf(false)}
    Box(modifier) {
        OutlinedButton(onClick={open=true;onOpen()},enabled=enabled,
            modifier=Modifier.fillMaxWidth().heightIn(min=48.dp).semantics {contentDescription=label},
            contentPadding=PaddingValues(horizontal=8.dp,vertical=4.dp)) {
            Text(value,Modifier.weight(1f),style=DetailStyle.label)
            Text("▾",style=DetailStyle.label)
        }
        DropdownMenu(open,{open=false},modifier=Modifier.heightIn(max=380.dp)) {
            DropdownMenuItem(text={Text(manualLabel)},onClick={open=false;onManual()})
            if(options.isNotEmpty())HorizontalDivider(color=MaterialTheme.colorScheme.outlineVariant)
            options.forEach {option->DropdownMenuItem(text={Column {
                Text(option.label,style=MaterialTheme.typography.bodyMedium)
                Text(option.value,style=DetailStyle.label,color=MaterialTheme.colorScheme.onSurfaceVariant)
            }},onClick={open=false;onSelect(option.id)})}
            if(loading)DropdownMenuItem(text={Text("Cargando acontecimientos…",style=DetailStyle.note)},onClick={},enabled=false)
            error?.let {DropdownMenuItem(text={Text(it,style=DetailStyle.note)},onClick={},enabled=false)}
        }
    }
}

@Composable fun eventDatePicker(date:LocalDate,onDate:(LocalDate)->Unit):()->Unit {
    val context=LocalContext.current
    return {DatePickerDialog(context,{_,y,m,d->onDate(LocalDate.of(y,m+1,d))},date.year,date.monthValue-1,date.dayOfMonth).apply {
        datePicker.minDate=PlannerClock.MIN_DATE.atStartOfDay(ZoneId.systemDefault()).toInstant().toEpochMilli()
        datePicker.maxDate=PlannerClock.MAX_DATE.atTime(23,59).atZone(ZoneId.systemDefault()).toInstant().toEpochMilli()
        show()
    }}
}
@Composable fun eventTimePicker(time:LocalTime,onTime:(LocalTime)->Unit):()->Unit {
    val context=LocalContext.current
    return {TimePickerDialog(context,{_,h,m->onTime(LocalTime.of(h,m))},time.hour,time.minute,true).show()}
}

/** Include the UTC offset only when needed to distinguish two occurrences of a local time. */
fun eventMenuTime(instant:Instant,zone:ZoneId):String {
    val z=instant.atZone(zone)
    return z.format(DateTimeFormatter.ofPattern("HH:mm",Locale.forLanguageTag("es-AR")))+
        if(zone.rules.getValidOffsets(z.toLocalDateTime()).size>1) " UTC${z.offset}" else ""
}
