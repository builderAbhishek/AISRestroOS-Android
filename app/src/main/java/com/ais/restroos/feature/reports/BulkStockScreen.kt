package com.ais.restroos.feature.reports

import android.app.DatePickerDialog
import android.widget.Toast
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.filled.CalendarToday
import androidx.compose.material.icons.filled.Delete
import androidx.compose.material.icons.filled.Inventory2
import androidx.compose.material.icons.filled.Person
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.IconButton
import androidx.compose.material3.TextButton
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.ModalBottomSheet
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.rememberModalBottomSheetState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.ais.restroos.core.theme.BackgroundLight
import com.ais.restroos.core.theme.DarkNavy
import com.ais.restroos.core.theme.LightBorder
import com.ais.restroos.core.theme.RoyalBlue
import com.ais.restroos.core.theme.StatusGreen
import com.ais.restroos.core.theme.StatusRed
import com.ais.restroos.core.theme.SurfaceWhite
import com.ais.restroos.core.theme.TextSecondary
import com.ais.restroos.data.remote.dtos.BulkStockIssueDto
import com.ais.restroos.data.remote.dtos.BulkStockItemDto
import com.ais.restroos.data.remote.dtos.IssueBulkStockRequest
import com.ais.restroos.data.remote.dtos.StaffMemberDto
import com.ais.restroos.data.repository.BulkStockRepository
import kotlinx.coroutines.launch
import java.text.DecimalFormat
import java.text.SimpleDateFormat
import java.util.Calendar
import java.util.Date
import java.util.Locale

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun BulkStockScreen(
    onBackClick: () -> Unit,
    modifier: Modifier = Modifier
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val qtyFormat = remember { DecimalFormat("#,##0.##") }
    val moneyFormat = remember { DecimalFormat("#,##0.00") }

    val bulkItems by BulkStockRepository.bulkItems.collectAsState()
    val issues by BulkStockRepository.issues.collectAsState()
    val staffMembers by BulkStockRepository.staffMembers.collectAsState()
    val isLoading by BulkStockRepository.isLoading.collectAsState()
    val errorMessage by BulkStockRepository.errorMessage.collectAsState()

    var selectedTab by remember { mutableIntStateOf(0) } // 0 = Store Stock, 1 = Issue Register
    var selectedItemForIssue by remember { mutableStateOf<BulkStockItemDto?>(null) }
    var staffSearchFilter by remember { mutableStateOf("") }
    var selectedItemFilterId by remember { mutableStateOf<String?>(null) }
    var itemToDelete by remember { mutableStateOf<BulkStockItemDto?>(null) }
    var issueToDelete by remember { mutableStateOf<BulkStockIssueDto?>(null) }
    var isDeleting by remember { mutableStateOf(false) }

    LaunchedEffect(Unit) {
        BulkStockRepository.loadAll()
    }

    Column(
        modifier = modifier
            .fillMaxSize()
            .background(BackgroundLight)
    ) {
        // Header
        Surface(
            modifier = Modifier.fillMaxWidth(),
            color = Color(0xFF0F172A),
            shape = RoundedCornerShape(bottomStart = 20.dp, bottomEnd = 20.dp)
        ) {
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(horizontal = 12.dp, vertical = 14.dp),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.SpaceBetween
            ) {
                Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.weight(1f)) {
                    IconButtonSafe(onClick = onBackClick) {
                        androidx.compose.material3.Icon(
                            imageVector = Icons.AutoMirrored.Filled.ArrowBack,
                            contentDescription = "Back",
                            tint = Color.White,
                            modifier = Modifier.size(24.dp)
                        )
                    }
                    Spacer(modifier = Modifier.width(4.dp))
                    Column {
                        Text(
                            text = "Bulk Store & Staff Issue",
                            style = MaterialTheme.typography.titleLarge.copy(
                                fontWeight = FontWeight.Bold,
                                fontSize = 19.sp,
                                color = Color.White
                            )
                        )
                        Text(
                            text = "Online Store Stock • Staff Issue Tracker",
                            style = MaterialTheme.typography.bodySmall.copy(
                                fontSize = 11.5.sp,
                                color = Color(0xFFCBD5E1)
                            )
                        )
                    }
                }

                IconButtonSafe(onClick = { scope.launch { BulkStockRepository.loadAll() } }) {
                    androidx.compose.material3.Icon(
                        imageVector = Icons.Default.Refresh,
                        contentDescription = "Refresh",
                        tint = Color.White,
                        modifier = Modifier.size(22.dp)
                    )
                }
            }
        }

        // 2 Tabs: Store Stock vs Issue Register
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .padding(horizontal = 14.dp, vertical = 10.dp),
            horizontalArrangement = Arrangement.spacedBy(8.dp)
        ) {
            TabChip(
                label = "Store Stock (${bulkItems.size})",
                selected = selectedTab == 0,
                onClick = { selectedTab = 0 },
                modifier = Modifier.weight(1f)
            )
            TabChip(
                label = "Issue Register (${issues.size})",
                selected = selectedTab == 1,
                onClick = { selectedTab = 1 },
                modifier = Modifier.weight(1f)
            )
        }

        if (isLoading && bulkItems.isEmpty() && issues.isEmpty()) {
            Box(modifier = Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                CircularProgressIndicator(color = RoyalBlue)
            }
        } else if (!errorMessage.isNullOrBlank() && bulkItems.isEmpty()) {
            Box(modifier = Modifier.fillMaxSize().padding(24.dp), contentAlignment = Alignment.Center) {
                Column(horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    Text(
                        text = errorMessage ?: "Failed to load",
                        color = StatusRed,
                        fontSize = 13.5.sp,
                        fontWeight = FontWeight.Medium
                    )
                    Button(
                        onClick = { scope.launch { BulkStockRepository.loadAll() } },
                        colors = ButtonDefaults.buttonColors(containerColor = RoyalBlue)
                    ) {
                        Text("Retry", color = Color.White)
                    }
                }
            }
        } else if (selectedTab == 0) {
            if (bulkItems.isEmpty()) {
                Box(modifier = Modifier.fillMaxSize().padding(24.dp), contentAlignment = Alignment.Center) {
                    Column(horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(8.dp)) {
                        androidx.compose.material3.Icon(
                            imageVector = Icons.Default.Inventory2,
                            contentDescription = null,
                            tint = TextSecondary,
                            modifier = Modifier.size(44.dp)
                        )
                        Text(
                            text = "No Bulk Store Items Yet",
                            fontWeight = FontWeight.Bold,
                            color = DarkNavy,
                            fontSize = 15.sp
                        )
                        Text(
                            text = "Select 'Bulk Stock (Store)' when adding an expense in Daily Hisaab — it will appear here automatically.",
                            color = TextSecondary,
                            fontSize = 12.5.sp
                        )
                    }
                }
            } else {
                LazyColumn(
                    modifier = Modifier.fillMaxSize(),
                    contentPadding = PaddingValues(horizontal = 14.dp, vertical = 6.dp),
                    verticalArrangement = Arrangement.spacedBy(10.dp)
                ) {
                    items(bulkItems, key = { it.id }) { item ->
                        BulkStockItemCard(
                            item = item,
                            qtyFormat = qtyFormat,
                            moneyFormat = moneyFormat,
                            onIssueClick = { selectedItemForIssue = item },
                            onViewHistoryClick = {
                                selectedItemFilterId = item.id
                                selectedTab = 1
                            },
                            onDeleteClick = { itemToDelete = item }
                        )
                    }
                }
            }
        } else {
            val filteredIssues = remember(issues, staffSearchFilter, selectedItemFilterId) {
                issues.filter { issue ->
                    val matchesItem = selectedItemFilterId == null || issue.bulk_item_id == selectedItemFilterId
                    val q = staffSearchFilter.trim().lowercase()
                    val matchesStaff = q.isEmpty() ||
                        issue.issued_to_name.lowercase().contains(q) ||
                        issue.item_name.lowercase().contains(q)
                    matchesItem && matchesStaff
                }
            }

            Column(modifier = Modifier.fillMaxSize()) {
                // Filter bar
                Column(
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(horizontal = 14.dp, vertical = 4.dp),
                    verticalArrangement = Arrangement.spacedBy(8.dp)
                ) {
                    OutlinedTextField(
                        value = staffSearchFilter,
                        onValueChange = { staffSearchFilter = it },
                        placeholder = { Text("Search by staff or item name...", fontSize = 12.5.sp) },
                        singleLine = true,
                        modifier = Modifier.fillMaxWidth(),
                        colors = OutlinedTextFieldDefaults.colors(
                            focusedBorderColor = RoyalBlue,
                            unfocusedBorderColor = LightBorder,
                            focusedContainerColor = SurfaceWhite,
                            unfocusedContainerColor = SurfaceWhite
                        )
                    )

                    if (bulkItems.isNotEmpty()) {
                        LazyRow(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                            item {
                                FilterPill(
                                    label = "All Items",
                                    selected = selectedItemFilterId == null,
                                    onClick = { selectedItemFilterId = null }
                                )
                            }
                            items(bulkItems, key = { it.id }) { bItem ->
                                FilterPill(
                                    label = bItem.item_name,
                                    selected = selectedItemFilterId == bItem.id,
                                    onClick = { selectedItemFilterId = bItem.id }
                                )
                            }
                        }
                    }
                }

                if (filteredIssues.isEmpty()) {
                    Box(modifier = Modifier.fillMaxSize().padding(24.dp), contentAlignment = Alignment.Center) {
                        Text(
                            text = "No issue records found",
                            color = TextSecondary,
                            fontSize = 13.5.sp
                        )
                    }
                } else {
                    LazyColumn(
                        modifier = Modifier.fillMaxSize(),
                        contentPadding = PaddingValues(horizontal = 14.dp, vertical = 8.dp),
                        verticalArrangement = Arrangement.spacedBy(8.dp)
                    ) {
                        items(filteredIssues, key = { it.id }) { issue ->
                            BulkIssueHistoryCard(
                                issue = issue,
                                qtyFormat = qtyFormat,
                                moneyFormat = moneyFormat,
                                onDeleteClick = { issueToDelete = issue }
                            )
                        }
                    }
                }
            }
        }
    }

    // Delete Store Stock Item Confirmation
    itemToDelete?.let { target ->
        AlertDialog(
            onDismissRequest = { if (!isDeleting) itemToDelete = null },
            containerColor = SurfaceWhite,
            shape = RoundedCornerShape(16.dp),
            title = { Text("Delete Store Stock Item?", fontWeight = FontWeight.Bold, color = DarkNavy) },
            text = {
                Text("Delete '${target.item_name}' and its issue history from Store Stock?")
            },
            confirmButton = {
                Button(
                    onClick = {
                        if (isDeleting) return@Button
                        isDeleting = true
                        scope.launch {
                            try {
                                val res = BulkStockRepository.deleteBulkStock(target.id)
                                if (res.isSuccess) {
                                    Toast.makeText(context, "Store stock deleted!", Toast.LENGTH_SHORT).show()
                                    itemToDelete = null
                                } else {
                                    Toast.makeText(context, res.exceptionOrNull()?.message ?: "Delete failed", Toast.LENGTH_SHORT).show()
                                }
                            } finally {
                                isDeleting = false
                            }
                        }
                    },
                    enabled = !isDeleting,
                    colors = ButtonDefaults.buttonColors(containerColor = StatusRed)
                ) {
                    Text("Delete", color = Color.White, fontWeight = FontWeight.Bold)
                }
            },
            dismissButton = {
                TextButton(onClick = { if (!isDeleting) itemToDelete = null }) {
                    Text("Cancel")
                }
            }
        )
    }

    // Delete Issue Register Entry Confirmation
    issueToDelete?.let { target ->
        AlertDialog(
            onDismissRequest = { if (!isDeleting) issueToDelete = null },
            containerColor = SurfaceWhite,
            shape = RoundedCornerShape(16.dp),
            title = { Text("Delete Issue Entry?", fontWeight = FontWeight.Bold, color = DarkNavy) },
            text = {
                Text("Delete issue of ${qtyFormat.format(target.quantity)} ${target.unit} ${target.item_name} (${target.issued_to_name})? This quantity will be restored to Store Stock.")
            },
            confirmButton = {
                Button(
                    onClick = {
                        if (isDeleting) return@Button
                        isDeleting = true
                        scope.launch {
                            try {
                                val res = BulkStockRepository.deleteBulkStockIssue(target.id)
                                if (res.isSuccess) {
                                    Toast.makeText(context, "Issue deleted & stock restored!", Toast.LENGTH_SHORT).show()
                                    issueToDelete = null
                                } else {
                                    Toast.makeText(context, res.exceptionOrNull()?.message ?: "Delete failed", Toast.LENGTH_SHORT).show()
                                }
                            } finally {
                                isDeleting = false
                            }
                        }
                    },
                    enabled = !isDeleting,
                    colors = ButtonDefaults.buttonColors(containerColor = StatusRed)
                ) {
                    Text("Delete", color = Color.White, fontWeight = FontWeight.Bold)
                }
            },
            dismissButton = {
                TextButton(onClick = { if (!isDeleting) issueToDelete = null }) {
                    Text("Cancel")
                }
            }
        )
    }

    // Issue Stock Bottom Sheet
    selectedItemForIssue?.let { item ->
        IssueBulkStockSheet(
            item = item,
            staffMembers = staffMembers,
            qtyFormat = qtyFormat,
            moneyFormat = moneyFormat,
            onDismiss = { selectedItemForIssue = null },
            onConfirmIssue = { req ->
                scope.launch {
                    val result = BulkStockRepository.issueStock(req)
                    result.onSuccess {
                        Toast.makeText(context, "${qtyFormat.format(req.quantity)} ${item.unit} issued to ${req.issued_to_name}", Toast.LENGTH_SHORT).show()
                        selectedItemForIssue = null
                    }.onFailure { err ->
                        Toast.makeText(context, err.message ?: "Failed to issue stock", Toast.LENGTH_LONG).show()
                    }
                }
            }
        )
    }
}

@Composable
private fun IconButtonSafe(
    onClick: () -> Unit,
    content: @Composable () -> Unit
) {
    androidx.compose.material3.IconButton(onClick = onClick, content = content)
}

@Composable
private fun TabChip(
    label: String,
    selected: Boolean,
    onClick: () -> Unit,
    modifier: Modifier = Modifier
) {
    Surface(
        modifier = modifier.clickable { onClick() },
        shape = RoundedCornerShape(10.dp),
        color = if (selected) RoyalBlue else SurfaceWhite,
        border = BorderStroke(1.dp, if (selected) RoyalBlue else LightBorder)
    ) {
        Text(
            text = label,
            fontSize = 12.5.sp,
            fontWeight = FontWeight.Bold,
            color = if (selected) Color.White else DarkNavy,
            textAlign = androidx.compose.ui.text.style.TextAlign.Center,
            modifier = Modifier
                .fillMaxWidth()
                .padding(vertical = 10.dp, horizontal = 10.dp),
            maxLines = 1,
            overflow = TextOverflow.Ellipsis
        )
    }
}

@Composable
private fun FilterPill(
    label: String,
    selected: Boolean,
    onClick: () -> Unit
) {
    Surface(
        modifier = Modifier.clickable { onClick() },
        shape = RoundedCornerShape(18.dp),
        color = if (selected) DarkNavy else SurfaceWhite,
        border = BorderStroke(1.dp, if (selected) DarkNavy else LightBorder)
    ) {
        Text(
            text = label,
            fontSize = 11.5.sp,
            fontWeight = FontWeight.SemiBold,
            color = if (selected) Color.White else DarkNavy,
            modifier = Modifier.padding(horizontal = 11.dp, vertical = 6.dp),
            maxLines = 1,
            overflow = TextOverflow.Ellipsis
        )
    }
}

@Composable
private fun BulkStockItemCard(
    item: BulkStockItemDto,
    qtyFormat: DecimalFormat,
    moneyFormat: DecimalFormat,
    onIssueClick: () -> Unit,
    onViewHistoryClick: () -> Unit,
    onDeleteClick: () -> Unit
) {
    val ratio = if (item.total_purchased_qty > 0) {
        (item.current_stock / item.total_purchased_qty).toFloat().coerceIn(0f, 1f)
    } else 0f
    val isLow = item.current_stock <= 0.0 || ratio <= 0.2f

    Card(
        modifier = Modifier.fillMaxWidth(),
        shape = RoundedCornerShape(14.dp),
        colors = CardDefaults.cardColors(containerColor = SurfaceWhite),
        border = BorderStroke(1.dp, LightBorder)
    ) {
        Column(modifier = Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Row(
                modifier = Modifier.fillMaxWidth(),
                horizontalArrangement = Arrangement.SpaceBetween,
                verticalAlignment = Alignment.CenterVertically
            ) {
                Column(modifier = Modifier.weight(1f)) {
                    Text(
                        text = item.item_name,
                        fontWeight = FontWeight.Bold,
                        fontSize = 15.5.sp,
                        color = DarkNavy,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis
                    )
                    Text(
                        text = "${item.category} • Avg ₹${moneyFormat.format(item.avg_unit_cost)}/${item.unit}",
                        fontSize = 11.5.sp,
                        color = TextSecondary
                    )
                }

                Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(4.dp)) {
                    Surface(
                        shape = RoundedCornerShape(8.dp),
                        color = if (isLow) Color(0xFFFEE2E2) else Color(0xFFDCFCE7)
                    ) {
                        Text(
                            text = "${qtyFormat.format(item.current_stock)} ${item.unit} left",
                            fontSize = 12.sp,
                            fontWeight = FontWeight.Bold,
                            color = if (isLow) StatusRed else StatusGreen,
                            modifier = Modifier.padding(horizontal = 9.dp, vertical = 4.dp)
                        )
                    }
                    IconButton(
                        onClick = onDeleteClick,
                        modifier = Modifier.size(32.dp)
                    ) {
                        androidx.compose.material3.Icon(
                            imageVector = Icons.Default.Delete,
                            contentDescription = "Delete Stock Item",
                            tint = StatusRed,
                            modifier = Modifier.size(18.dp)
                        )
                    }
                }
            }

            LinearProgressIndicator(
                progress = { ratio },
                modifier = Modifier
                    .fillMaxWidth()
                    .height(6.dp)
                    .clip(RoundedCornerShape(4.dp)),
                color = if (isLow) StatusRed else RoyalBlue,
                trackColor = Color(0xFFE2E8F0)
            )

            Row(
                modifier = Modifier.fillMaxWidth(),
                horizontalArrangement = Arrangement.SpaceBetween
            ) {
                Text(
                    text = "Total Purchased: ${qtyFormat.format(item.total_purchased_qty)} ${item.unit}",
                    fontSize = 11.5.sp,
                    color = TextSecondary
                )
                Text(
                    text = "Total Issued: ${qtyFormat.format(item.total_issued_qty)} ${item.unit}",
                    fontSize = 11.5.sp,
                    fontWeight = FontWeight.SemiBold,
                    color = DarkNavy
                )
            }

            Row(
                modifier = Modifier.fillMaxWidth(),
                horizontalArrangement = Arrangement.spacedBy(8.dp)
            ) {
                Surface(
                    modifier = Modifier
                        .weight(1f)
                        .clickable { onViewHistoryClick() },
                    shape = RoundedCornerShape(8.dp),
                    color = BackgroundLight,
                    border = BorderStroke(1.dp, LightBorder)
                ) {
                    Box(contentAlignment = Alignment.Center, modifier = Modifier.padding(vertical = 10.dp)) {
                        Text(
                            text = "View History",
                            fontSize = 12.5.sp,
                            fontWeight = FontWeight.SemiBold,
                            color = DarkNavy
                        )
                    }
                }

                Button(
                    onClick = onIssueClick,
                    enabled = item.current_stock > 0.0,
                    modifier = Modifier.weight(1f),
                    shape = RoundedCornerShape(8.dp),
                    colors = ButtonDefaults.buttonColors(
                        containerColor = RoyalBlue,
                        contentColor = Color.White,
                        disabledContainerColor = Color(0xFFCBD5E1),
                        disabledContentColor = Color(0xFF475569)
                    )
                ) {
                    Text(
                        text = if (item.current_stock > 0.0) "Issue Stock" else "Out of Stock",
                        fontSize = 12.5.sp,
                        fontWeight = FontWeight.Bold
                    )
                }
            }
        }
    }
}

@Composable
private fun BulkIssueHistoryCard(
    issue: BulkStockIssueDto,
    qtyFormat: DecimalFormat,
    moneyFormat: DecimalFormat,
    onDeleteClick: () -> Unit
) {
    Card(
        modifier = Modifier.fillMaxWidth(),
        shape = RoundedCornerShape(12.dp),
        colors = CardDefaults.cardColors(containerColor = SurfaceWhite),
        border = BorderStroke(1.dp, LightBorder)
    ) {
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .padding(horizontal = 12.dp, vertical = 10.dp),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.SpaceBetween
        ) {
            Column(modifier = Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(3.dp)) {
                Text(
                    text = "${issue.item_name} • ${qtyFormat.format(issue.quantity)} ${issue.unit}",
                    fontWeight = FontWeight.Bold,
                    fontSize = 14.sp,
                    color = DarkNavy
                )
                Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(4.dp)) {
                    androidx.compose.material3.Icon(
                        imageVector = Icons.Default.Person,
                        contentDescription = null,
                        tint = RoyalBlue,
                        modifier = Modifier.size(13.dp)
                    )
                    Text(
                        text = "Issued to: ${issue.issued_to_name}",
                        fontSize = 12.sp,
                        fontWeight = FontWeight.SemiBold,
                        color = RoyalBlue
                    )
                }
                Text(
                    text = buildString {
                        append(issue.issue_date)
                        if (issue.notes.isNotBlank()) append(" • ${issue.notes}")
                    },
                    fontSize = 11.sp,
                    color = TextSecondary
                )
            }

            Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                Column(horizontalAlignment = Alignment.End) {
                    Text(
                        text = "₹${moneyFormat.format(issue.total_cost)}",
                        fontWeight = FontWeight.Bold,
                        fontSize = 13.5.sp,
                        color = DarkNavy
                    )
                    Text(
                        text = "Est. Cost",
                        fontSize = 10.sp,
                        color = TextSecondary
                    )
                }
                IconButton(
                    onClick = onDeleteClick,
                    modifier = Modifier.size(32.dp)
                ) {
                    androidx.compose.material3.Icon(
                        imageVector = Icons.Default.Delete,
                        contentDescription = "Delete Issue Entry",
                        tint = StatusRed,
                        modifier = Modifier.size(18.dp)
                    )
                }
            }
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun IssueBulkStockSheet(
    item: BulkStockItemDto,
    staffMembers: List<StaffMemberDto>,
    qtyFormat: DecimalFormat,
    moneyFormat: DecimalFormat,
    onDismiss: () -> Unit,
    onConfirmIssue: (IssueBulkStockRequest) -> Unit
) {
    val context = LocalContext.current
    val sheetState = rememberModalBottomSheetState(skipPartiallyExpanded = true)
    val dbDateFormat = remember { SimpleDateFormat("yyyy-MM-dd", Locale.US) }

    var qtyText by remember { mutableStateOf("") }
    var staffName by remember { mutableStateOf("") }
    var selectedStaffId by remember { mutableStateOf<String?>(null) }
    var issueDate by remember { mutableStateOf(dbDateFormat.format(Date())) }
    var notes by remember { mutableStateOf("") }

    ModalBottomSheet(
        onDismissRequest = onDismiss,
        sheetState = sheetState,
        containerColor = SurfaceWhite
    ) {
        Column(
            modifier = Modifier
                .fillMaxWidth()
                .padding(horizontal = 18.dp, vertical = 8.dp)
                .padding(bottom = 28.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp)
        ) {
            Column {
                Text(
                    text = "Issue Stock: ${item.item_name}",
                    fontWeight = FontWeight.Bold,
                    fontSize = 18.sp,
                    color = DarkNavy
                )
                Text(
                    text = "Available in Store: ${qtyFormat.format(item.current_stock)} ${item.unit} (₹${moneyFormat.format(item.avg_unit_cost)}/${item.unit})",
                    fontSize = 12.sp,
                    color = StatusGreen,
                    fontWeight = FontWeight.SemiBold
                )
            }

            OutlinedTextField(
                value = qtyText,
                onValueChange = { qtyText = it },
                label = { Text("Quantity to Issue (${item.unit}) *", fontSize = 13.sp) },
                placeholder = { Text("e.g. 5", fontSize = 12.sp) },
                keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                singleLine = true,
                modifier = Modifier.fillMaxWidth(),
                colors = OutlinedTextFieldDefaults.colors(focusedBorderColor = RoyalBlue, unfocusedBorderColor = LightBorder)
            )

            if (staffMembers.isNotEmpty()) {
                Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
                    Text(
                        text = "Select Staff (or type name below):",
                        fontSize = 11.5.sp,
                        color = TextSecondary
                    )
                    LazyRow(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        items(staffMembers, key = { it.id }) { staff ->
                            val isSelected = selectedStaffId == staff.id
                            FilterPill(
                                label = staff.name,
                                selected = isSelected,
                                onClick = {
                                    selectedStaffId = staff.id
                                    staffName = staff.name
                                }
                            )
                        }
                    }
                }
            }

            OutlinedTextField(
                value = staffName,
                onValueChange = {
                    staffName = it
                    selectedStaffId = null
                },
                label = { Text("Issued To (Staff / Person Name) *", fontSize = 13.sp) },
                placeholder = { Text("e.g. Ramesh (Kitchen)", fontSize = 12.sp) },
                singleLine = true,
                modifier = Modifier.fillMaxWidth(),
                colors = OutlinedTextFieldDefaults.colors(focusedBorderColor = RoyalBlue, unfocusedBorderColor = LightBorder)
            )

            Surface(
                modifier = Modifier
                    .fillMaxWidth()
                    .clickable {
                        val cal = Calendar.getInstance()
                        DatePickerDialog(
                            context,
                            { _, y, m, d ->
                                val c = Calendar.getInstance()
                                c.set(y, m, d)
                                issueDate = dbDateFormat.format(c.time)
                            },
                            cal.get(Calendar.YEAR),
                            cal.get(Calendar.MONTH),
                            cal.get(Calendar.DAY_OF_MONTH)
                        ).show()
                    },
                shape = RoundedCornerShape(8.dp),
                color = BackgroundLight,
                border = BorderStroke(1.dp, LightBorder)
            ) {
                Row(
                    modifier = Modifier.padding(horizontal = 12.dp, vertical = 11.dp),
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(8.dp)
                ) {
                    androidx.compose.material3.Icon(
                        imageVector = Icons.Default.CalendarToday,
                        contentDescription = null,
                        tint = RoyalBlue,
                        modifier = Modifier.size(16.dp)
                    )
                    Text(
                        text = "Issue Date: $issueDate",
                        fontSize = 13.sp,
                        fontWeight = FontWeight.Medium,
                        color = DarkNavy
                    )
                }
            }

            OutlinedTextField(
                value = notes,
                onValueChange = { notes = it },
                label = { Text("Note / Purpose (Optional)", fontSize = 13.sp) },
                placeholder = { Text("e.g. Evening kitchen frying", fontSize = 12.sp) },
                singleLine = true,
                modifier = Modifier.fillMaxWidth(),
                colors = OutlinedTextFieldDefaults.colors(focusedBorderColor = RoyalBlue, unfocusedBorderColor = LightBorder)
            )

            val parsedQty = qtyText.toDoubleOrNull() ?: 0.0
            if (parsedQty > 0.0) {
                val estCost = parsedQty * item.avg_unit_cost
                Text(
                    text = "Estimated Kitchen Cost: ₹${moneyFormat.format(estCost)}",
                    fontSize = 12.5.sp,
                    fontWeight = FontWeight.Bold,
                    color = RoyalBlue
                )
            }

            Button(
                onClick = {
                    val qty = qtyText.toDoubleOrNull()
                    if (qty == null || qty <= 0.0) {
                        Toast.makeText(context, "Please enter a valid quantity", Toast.LENGTH_SHORT).show()
                        return@Button
                    }
                    if (qty > item.current_stock + 0.0001) {
                        Toast.makeText(context, "Insufficient stock available (${qtyFormat.format(item.current_stock)} ${item.unit})", Toast.LENGTH_SHORT).show()
                        return@Button
                    }
                    if (staffName.isBlank()) {
                        Toast.makeText(context, "Please enter the staff or person name", Toast.LENGTH_SHORT).show()
                        return@Button
                    }

                    onConfirmIssue(
                        IssueBulkStockRequest(
                            bulk_item_id = item.id,
                            quantity = qty,
                            issued_to_name = staffName.trim(),
                            issued_to_user_id = selectedStaffId?.toIntOrNull(),
                            issue_date = issueDate,
                            notes = notes.trim().ifBlank { null }
                        )
                    )
                },
                modifier = Modifier.fillMaxWidth().height(48.dp),
                shape = RoundedCornerShape(8.dp),
                colors = ButtonDefaults.buttonColors(containerColor = RoyalBlue)
            ) {
                Text("Confirm Issue", fontSize = 15.sp, fontWeight = FontWeight.Bold, color = Color.White)
            }
        }
    }
}
