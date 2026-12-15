package com.ais.restroos.feature.reports

import android.widget.Toast
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.KeyboardArrowLeft
import androidx.compose.material.icons.automirrored.filled.KeyboardArrowRight
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.ais.restroos.core.components.DarkNavyHeaderBar
import com.ais.restroos.core.theme.*
import com.ais.restroos.data.remote.RetrofitClient
import com.ais.restroos.data.remote.dtos.StaffSalarySummaryDto
import kotlinx.coroutines.launch
import java.text.SimpleDateFormat
import java.util.Calendar
import java.util.Locale

@Composable
fun AttendanceReportScreen(
    onBackClick: () -> Unit,
    modifier: Modifier = Modifier
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val monthFormat = remember { SimpleDateFormat("yyyy-MM", Locale.US) }

    var selectedMonth by remember { mutableStateOf(monthFormat.format(Calendar.getInstance().time)) }
    var isLoading by remember { mutableStateOf(true) }
    var reportRows by remember { mutableStateOf<List<StaffSalarySummaryDto>>(emptyList()) }

    fun loadReport(month: String = selectedMonth) {
        scope.launch {
            isLoading = true
            try {
                val resp = RetrofitClient.apiService.getStaffSalaryReport(month)
                if (resp.isSuccessful && resp.body()?.status == "success") {
                    reportRows = resp.body()?.data ?: emptyList()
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
        loadReport(selectedMonth)
    }

    LaunchedEffect(Unit) {
        loadReport(selectedMonth)
    }

    Column(
        modifier = modifier
            .fillMaxSize()
            .background(BackgroundLight)
    ) {
        DarkNavyHeaderBar(
            title = "Attendance Report",
            subtitle = "Monthly Staff Attendance Summary",
            onBackClick = onBackClick
        ) {
            IconButton(onClick = { loadReport(selectedMonth) }) {
                Icon(Icons.Default.Refresh, contentDescription = "Refresh", tint = Color.White)
            }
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
        } else if (reportRows.isEmpty()) {
            Box(modifier = Modifier.fillMaxSize().padding(24.dp), contentAlignment = Alignment.Center) {
                Text("No staff attendance records for $selectedMonth.", color = TextSecondary, fontSize = 13.sp)
            }
        } else {
            LazyColumn(
                modifier = Modifier.fillMaxSize(),
                contentPadding = PaddingValues(horizontal = 16.dp, vertical = 6.dp),
                verticalArrangement = Arrangement.spacedBy(10.dp)
            ) {
                items(reportRows, key = { it.staffId }) { row ->
                    val totalMarked = row.presentDays + row.halfDays + row.absentDays + row.leaveDays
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
                                    Text(row.staffName, fontWeight = FontWeight.Bold, fontSize = 15.sp, color = DarkNavy)
                                    Text("${row.designation} • $totalMarked days marked", fontSize = 11.5.sp, color = TextSecondary)
                                }
                            }

                            Row(
                                modifier = Modifier.fillMaxWidth(),
                                horizontalArrangement = Arrangement.spacedBy(6.dp)
                            ) {
                                AttendanceStatChip("Present: ${row.presentDays}", StatusGreen, Modifier.weight(1f))
                                AttendanceStatChip("Half: ${row.halfDays}", StatusAmber, Modifier.weight(1f))
                                AttendanceStatChip("Absent: ${row.absentDays}", StatusRed, Modifier.weight(1f))
                                AttendanceStatChip("Leave: ${row.leaveDays}", RoyalBlue, Modifier.weight(1f))
                            }
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun AttendanceStatChip(label: String, color: Color, modifier: Modifier = Modifier) {
    Surface(
        modifier = modifier,
        shape = RoundedCornerShape(8.dp),
        color = color.copy(alpha = 0.12f)
    ) {
        Box(contentAlignment = Alignment.Center, modifier = Modifier.padding(vertical = 6.dp)) {
            Text(text = label, fontSize = 11.sp, fontWeight = FontWeight.Bold, color = color)
        }
    }
}
