package com.ais.restroos.feature.settings

import android.widget.Toast
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.KeyboardArrowLeft
import androidx.compose.material.icons.automirrored.filled.KeyboardArrowRight
import androidx.compose.material.icons.filled.Add
import androidx.compose.material.icons.filled.Delete
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.ais.restroos.core.components.DarkNavyHeaderBar
import com.ais.restroos.core.theme.*
import com.ais.restroos.data.remote.RetrofitClient
import com.ais.restroos.data.remote.dtos.SaveAdvanceRequest
import com.ais.restroos.data.remote.dtos.StaffAdvanceDto
import com.ais.restroos.data.remote.dtos.StaffSalarySummaryDto
import kotlinx.coroutines.launch
import java.text.DecimalFormat
import java.text.SimpleDateFormat
import java.util.Calendar
import java.util.Locale

@Composable
fun StaffSalaryScreen(
    onBackClick: () -> Unit,
    initialTab: Int = 0, // 0 = Salary, 1 = Advances
    modifier: Modifier = Modifier
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val moneyFormat = remember { DecimalFormat("#,##0") }
    val dbDateFormat = remember { SimpleDateFormat("yyyy-MM-dd", Locale.US) }
    val monthFormat = remember { SimpleDateFormat("yyyy-MM", Locale.US) }

    var selectedTab by remember { mutableIntStateOf(initialTab) }
    var selectedMonth by remember { mutableStateOf(monthFormat.format(Calendar.getInstance().time)) }

    var isLoading by remember { mutableStateOf(true) }
    var isSaving by remember { mutableStateOf(false) }

    var salaryList by remember { mutableStateOf<List<StaffSalarySummaryDto>>(emptyList()) }
    var advancesList by remember { mutableStateOf<List<StaffAdvanceDto>>(emptyList()) }

    // Advance Dialog State
    var showAdvanceDialog by remember { mutableStateOf(false) }
    var advStaffId by remember { mutableStateOf("") }
    var advAmountText by remember { mutableStateOf("") }
    var advType by remember { mutableStateOf("ADVANCE") }
    var advNote by remember { mutableStateOf("") }
    var advDate by remember { mutableStateOf(dbDateFormat.format(Calendar.getInstance().time)) }

    fun loadAll(month: String = selectedMonth) {
        scope.launch {
            isLoading = true
            try {
                val salResp = RetrofitClient.apiService.getStaffSalaryReport(month)
                if (salResp.isSuccessful && salResp.body()?.status == "success") {
                    val rows = salResp.body()?.data ?: emptyList()
                    salaryList = rows
                    if (advStaffId.isBlank() && rows.isNotEmpty()) {
                        advStaffId = rows.first().staffId
                    }
                }
                val advResp = RetrofitClient.apiService.getStaffAdvances(month)
                if (advResp.isSuccessful && advResp.body()?.status == "success") {
                    advancesList = advResp.body()?.data ?: emptyList()
                }
            } catch (e: Exception) {
                Toast.makeText(context, e.localizedMessage ?: "Network error", Toast.LENGTH_SHORT).show()
            } finally {
                isLoading = false
            }
        }
    }

    fun shiftMonth(delta: Int) {
        val parts = selectedMonth.split("-")
        val cal = Calendar.getInstance()
        if (parts.size == 2) {
            cal.set(Calendar.YEAR, parts[0].toIntOrNull() ?: cal.get(Calendar.YEAR))
            cal.set(Calendar.MONTH, (parts[1].toIntOrNull() ?: 1) - 1)
        }
        cal.add(Calendar.MONTH, delta)
        selectedMonth = monthFormat.format(cal.time)
        loadAll(selectedMonth)
    }

    LaunchedEffect(Unit) {
        loadAll(selectedMonth)
    }

    if (showAdvanceDialog) {
        AlertDialog(
            onDismissRequest = { if (!isSaving) showAdvanceDialog = false },
            containerColor = SurfaceWhite,
            shape = RoundedCornerShape(18.dp),
            title = { Text("Add Advance / Deduction", fontWeight = FontWeight.Bold, color = DarkNavy) },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    Text("Select Staff:", fontSize = 12.sp, fontWeight = FontWeight.SemiBold, color = TextSecondary)
                    Row(
                        modifier = Modifier
                            .fillMaxWidth()
                            .horizontalScroll(rememberScrollState()),
                        horizontalArrangement = Arrangement.spacedBy(6.dp)
                    ) {
                        salaryList.forEach { st ->
                            FilterChip(
                                selected = advStaffId == st.staffId,
                                onClick = { advStaffId = st.staffId },
                                label = { Text(st.staffName, fontSize = 12.sp) }
                            )
                        }
                    }

                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        FilterChip(
                            selected = advType == "ADVANCE",
                            onClick = { advType = "ADVANCE" },
                            label = { Text("Cash Advance", fontSize = 12.sp) }
                        )
                        FilterChip(
                            selected = advType == "DEDUCTION",
                            onClick = { advType = "DEDUCTION" },
                            label = { Text("Deduction / Fine", fontSize = 12.sp) }
                        )
                    }

                    OutlinedTextField(
                        value = advAmountText,
                        onValueChange = { advAmountText = it.filter { ch -> ch.isDigit() || ch == '.' } },
                        label = { Text("Amount (₹) *") },
                        singleLine = true,
                        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                        modifier = Modifier.fillMaxWidth()
                    )

                    OutlinedTextField(
                        value = advDate,
                        onValueChange = { advDate = it },
                        label = { Text("Date (YYYY-MM-DD)") },
                        singleLine = true,
                        modifier = Modifier.fillMaxWidth()
                    )

                    OutlinedTextField(
                        value = advNote,
                        onValueChange = { advNote = it },
                        label = { Text("Reason / Note (Optional)") },
                        singleLine = true,
                        modifier = Modifier.fillMaxWidth()
                    )
                }
            },
            confirmButton = {
                Button(
                    onClick = {
                        val amt = advAmountText.toDoubleOrNull() ?: 0.0
                        if (advStaffId.isBlank() || amt <= 0.0) {
                            Toast.makeText(context, "Select staff and enter valid amount", Toast.LENGTH_SHORT).show()
                            return@Button
                        }
                        if (isSaving) return@Button
                        isSaving = true
                        scope.launch {
                            try {
                                val resp = RetrofitClient.apiService.saveStaffAdvance(
                                    SaveAdvanceRequest(
                                        staffId = advStaffId,
                                        amount = amt,
                                        entryDate = advDate.trim(),
                                        entryType = advType,
                                        note = advNote.trim()
                                    )
                                )
                                if (resp.isSuccessful && resp.body()?.status == "success") {
                                    Toast.makeText(context, "Recorded ₹${moneyFormat.format(amt)}!", Toast.LENGTH_SHORT).show()
                                    advAmountText = ""
                                    advNote = ""
                                    showAdvanceDialog = false
                                    loadAll(selectedMonth)
                                } else {
                                    Toast.makeText(context, "Failed to save", Toast.LENGTH_SHORT).show()
                                }
                            } catch (e: Exception) {
                                Toast.makeText(context, e.localizedMessage ?: "Network error", Toast.LENGTH_SHORT).show()
                            } finally {
                                isSaving = false
                            }
                        }
                    },
                    enabled = !isSaving,
                    colors = ButtonDefaults.buttonColors(containerColor = RoyalBlue)
                ) {
                    Text(if (isSaving) "Saving..." else "Save", color = Color.White, fontWeight = FontWeight.Bold)
                }
            },
            dismissButton = {
                TextButton(onClick = { if (!isSaving) showAdvanceDialog = false }) {
                    Text("Cancel")
                }
            }
        )
    }

    Scaffold(
        containerColor = BackgroundLight,
        floatingActionButton = {
            if (salaryList.isNotEmpty()) {
                ExtendedFloatingActionButton(
                    onClick = { showAdvanceDialog = true },
                    containerColor = RoyalBlue,
                    contentColor = Color.White
                ) {
                    Icon(Icons.Default.Add, contentDescription = null)
                    Spacer(modifier = Modifier.width(6.dp))
                    Text("Add Advance", fontWeight = FontWeight.Bold)
                }
            }
        }
    ) { paddingValues ->
        Column(
            modifier = modifier
                .fillMaxSize()
                .padding(bottom = paddingValues.calculateBottomPadding())
                .background(BackgroundLight)
        ) {
            DarkNavyHeaderBar(
                title = "Salary & Advances",
                subtitle = "Monthly Payroll, Advances & Deductions",
                onBackClick = onBackClick
            ) {
                IconButton(onClick = { loadAll(selectedMonth) }) {
                    Icon(Icons.Default.Refresh, contentDescription = "Refresh", tint = Color.White)
                }
            }

            TabRow(
                selectedTabIndex = selectedTab,
                containerColor = SurfaceWhite,
                contentColor = RoyalBlue
            ) {
                Tab(
                    selected = selectedTab == 0,
                    onClick = { selectedTab = 0 },
                    text = { Text("Monthly Salary", fontWeight = FontWeight.Bold, fontSize = 13.sp) }
                )
                Tab(
                    selected = selectedTab == 1,
                    onClick = { selectedTab = 1 },
                    text = { Text("Advances (${advancesList.size})", fontWeight = FontWeight.Bold, fontSize = 13.sp) }
                )
            }

            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(horizontal = 16.dp, vertical = 10.dp),
                horizontalArrangement = Arrangement.SpaceBetween,
                verticalAlignment = Alignment.CenterVertically
            ) {
                IconButton(onClick = { shiftMonth(-1) }) {
                    Icon(Icons.AutoMirrored.Filled.KeyboardArrowLeft, contentDescription = "Prev Month", tint = DarkNavy)
                }
                Surface(
                    shape = RoundedCornerShape(10.dp),
                    color = SurfaceWhite,
                    border = BorderStroke(1.dp, LightBorder)
                ) {
                    Text(
                        text = "Month: $selectedMonth",
                        fontWeight = FontWeight.Bold,
                        fontSize = 13.5.sp,
                        color = DarkNavy,
                        modifier = Modifier.padding(horizontal = 14.dp, vertical = 7.dp)
                    )
                }
                IconButton(onClick = { shiftMonth(1) }) {
                    Icon(Icons.AutoMirrored.Filled.KeyboardArrowRight, contentDescription = "Next Month", tint = DarkNavy)
                }
            }

            if (isLoading) {
                Box(modifier = Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                    CircularProgressIndicator(color = RoyalBlue)
                }
            } else if (selectedTab == 0) {
                if (salaryList.isEmpty()) {
                    Box(modifier = Modifier.fillMaxSize().padding(24.dp), contentAlignment = Alignment.Center) {
                        Text("No staff salary records found.", color = TextSecondary, fontSize = 13.sp)
                    }
                } else {
                    LazyColumn(
                        modifier = Modifier.fillMaxSize(),
                        contentPadding = PaddingValues(start = 16.dp, end = 16.dp, bottom = 90.dp),
                        verticalArrangement = Arrangement.spacedBy(10.dp)
                    ) {
                        items(salaryList, key = { it.staffId }) { sal ->
                            Card(
                                shape = RoundedCornerShape(14.dp),
                                colors = CardDefaults.cardColors(containerColor = SurfaceWhite),
                                border = BorderStroke(1.dp, LightBorder)
                            ) {
                                Column(
                                    modifier = Modifier
                                        .fillMaxWidth()
                                        .padding(14.dp),
                                    verticalArrangement = Arrangement.spacedBy(8.dp)
                                ) {
                                    Row(
                                        modifier = Modifier.fillMaxWidth(),
                                        horizontalArrangement = Arrangement.SpaceBetween,
                                        verticalAlignment = Alignment.CenterVertically
                                    ) {
                                        Column {
                                            Text(sal.staffName, fontWeight = FontWeight.Bold, fontSize = 15.sp, color = DarkNavy)
                                            Text("${sal.designation} • Base ₹${moneyFormat.format(sal.monthlySalary)}", fontSize = 11.5.sp, color = TextSecondary)
                                        }
                                        Surface(shape = RoundedCornerShape(8.dp), color = StatusGreenLight) {
                                            Text(
                                                text = "Pay: ₹${moneyFormat.format(sal.netPayable)}",
                                                fontWeight = FontWeight.Bold,
                                                fontSize = 13.sp,
                                                color = StatusGreen,
                                                modifier = Modifier.padding(horizontal = 10.dp, vertical = 4.dp)
                                            )
                                        }
                                    }
                                    HorizontalDivider(color = LightBorder)
                                    Text("P: ${sal.presentDays}  HD: ${sal.halfDays}  A: ${sal.absentDays}  L: ${sal.leaveDays}", fontSize = 11.5.sp, color = DarkNavy, fontWeight = FontWeight.Medium)
                                    Row(
                                        modifier = Modifier.fillMaxWidth(),
                                        horizontalArrangement = Arrangement.SpaceBetween
                                    ) {
                                        Text("Earned: ₹${moneyFormat.format(sal.earnedSalary)}", fontSize = 12.sp, color = DarkNavy)
                                        Text("Deducted: -₹${moneyFormat.format(sal.totalAdvances)}", fontSize = 12.sp, color = StatusRed, fontWeight = FontWeight.SemiBold)
                                    }
                                }
                            }
                        }
                    }
                }
            } else {
                if (advancesList.isEmpty()) {
                    Box(modifier = Modifier.fillMaxSize().padding(24.dp), contentAlignment = Alignment.Center) {
                        Text("No advances or deductions recorded for $selectedMonth.", color = TextSecondary, fontSize = 13.sp)
                    }
                } else {
                    LazyColumn(
                        modifier = Modifier.fillMaxSize(),
                        contentPadding = PaddingValues(start = 16.dp, end = 16.dp, bottom = 90.dp),
                        verticalArrangement = Arrangement.spacedBy(10.dp)
                    ) {
                        items(advancesList, key = { it.id }) { adv ->
                            Card(
                                shape = RoundedCornerShape(14.dp),
                                colors = CardDefaults.cardColors(containerColor = SurfaceWhite),
                                border = BorderStroke(1.dp, LightBorder)
                            ) {
                                Row(
                                    modifier = Modifier
                                        .fillMaxWidth()
                                        .padding(14.dp),
                                    horizontalArrangement = Arrangement.SpaceBetween,
                                    verticalAlignment = Alignment.CenterVertically
                                ) {
                                    Column(modifier = Modifier.weight(1f)) {
                                        Text(adv.staffName, fontWeight = FontWeight.Bold, fontSize = 14.5.sp, color = DarkNavy)
                                        Text("${adv.entryDate} • ${adv.entryType}", fontSize = 11.5.sp, color = TextSecondary)
                                        if (adv.note.isNotBlank()) {
                                            Text(adv.note, fontSize = 11.5.sp, color = TextSecondary)
                                        }
                                    }
                                    Row(verticalAlignment = Alignment.CenterVertically) {
                                        Text(
                                            text = "-₹${moneyFormat.format(adv.amount)}",
                                            fontWeight = FontWeight.Bold,
                                            fontSize = 15.sp,
                                            color = StatusRed
                                        )
                                        IconButton(onClick = {
                                            scope.launch {
                                                try {
                                                    val resp = RetrofitClient.apiService.deleteStaffAdvance(adv.id)
                                                    if (resp.isSuccessful) {
                                                        Toast.makeText(context, "Entry deleted", Toast.LENGTH_SHORT).show()
                                                        loadAll(selectedMonth)
                                                    }
                                                } catch (_: Exception) {}
                                            }
                                        }) {
                                            Icon(Icons.Default.Delete, contentDescription = "Delete", tint = StatusRed, modifier = Modifier.size(18.dp))
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
    }
}
