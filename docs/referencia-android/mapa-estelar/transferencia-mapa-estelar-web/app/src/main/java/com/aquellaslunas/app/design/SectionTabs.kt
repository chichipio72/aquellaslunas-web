package com.aquellaslunas.app.design

import androidx.compose.foundation.ExperimentalFoundationApi
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.relocation.BringIntoViewRequester
import androidx.compose.foundation.relocation.bringIntoViewRequester
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.selection.selectableGroup
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier
import androidx.compose.ui.layout.onGloballyPositioned
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.role
import androidx.compose.ui.semantics.semantics

data class SectionTab(val id:String,val label:String,val enabled:Boolean=true)

/** The existing Events chip row, shared with Explore. Keep it outside scrolling screen content.
 * Layout readiness is explicit so the restored/selected tab is revealed on the first layout,
 * as well as when selection changes. Disabled sections never change the destination.
 */
@OptIn(ExperimentalFoundationApi::class)
@Composable fun SectionTabs(tabs:List<SectionTab>,selected:String,onSelect:(String)->Unit,modifier:Modifier=Modifier) {
    Row(modifier.fillMaxWidth().horizontalScroll(rememberScrollState()).selectableGroup()
        .padding(horizontal=LunasSpace.medium),horizontalArrangement=Arrangement.spacedBy(LunasSpace.small)) {
        tabs.forEach {tab->key(tab.id) {
            val reveal=remember {BringIntoViewRequester()}
            var placed by remember {mutableStateOf(false)}
            val active=selected==tab.id
            LaunchedEffect(active,placed){if(active && placed)reveal.bringIntoView()}
            FilterChip(selected=active,onClick={onSelect(tab.id)},enabled=tab.enabled,
                modifier=Modifier.bringIntoViewRequester(reveal).onGloballyPositioned {placed=true}
                    .semantics {role=Role.Tab},
                label={Text(tab.label,style=MaterialTheme.typography.labelMedium)})
        }}
    }
}
