package com.ais.restroos.feature.settings

import android.app.DatePickerDialog
import android.widget.Toast
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.CalendarToday
import androidx.compose.material.icons.filled.Check
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.ais.restroos.core.components.DarkNavyHeaderBar
import com.ais.restroos.core.theme.*
import com.ais.restroos.data.remote.RetrofitClient
import com.ais.restroos.data.remote.dtos.AttendanceRecordInput
import com.ais.restroos.data.remote.dtos.SaveAttendanceRequest
import com.ais.restroos.data.remote.dtos.StaffAttendanceItemDto
import kotlinx.coroutines.launch
import java.text.SimpleDateFormat
import java.util.Calendar
import java.util.Locale

@Composable
fun StaffAttendanceScreen(
    onBackClick: () -> Unit,
    modifier: Modifier = Modifier
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val dbDateFormat = remember { SimpleDateFormat("yyyy-MM-dd", Locale.US) }

    var selectedDate by remember { mutableStateOf(dbDateFormat.format(Calendar.getInstance().time)) }
    var isLoading by remember { mutableStateOf(true) }
    var isSaving by remember { mutableStateOf(false) }

    var attendanceList by remember { mutableStateOf<List<StaffAttendanceItemDto>>(emptyList()) }
    var editedStatuses by remember { mutableStateOf<Map<String, String>>(emptyMap()) }

    fun loadAttendance(date: String = selectedDate) {
        scope.launch {
            isLoading = true
            try {
                val resp = RetrofitClient.apiService.getStaffAttendance(date)
                if (resp.isSuccessful && resp.body()?.status == "success") {
                    val items = resp.body()?.data ?: emptyList()
                    attendanceList = items
                    editedStatuses = items.associate { it.staffId to (if (it.status == "UNMARKED") "PRESENT" else it.status) }
                } else {
                    Toast.makeText(context, "Attendance API error (${resp.code()})", Toast.LENGTH_SHORT).show()
                }
            } catch (e: Exception) {
                Toast.makeText(context, e.localizedMessage ?: "Network error", Toast.LENGTH_SHORT).show()
            } finally {
                isLoading = false
            }
        }
    }

    LaunchedEffect(Unit) {
        loadAttendance(selectedDate)
    }

    val presentCount = editedStatuses.values.count { it == "PRESENT" }
    val halfCount = editedStatuses.values.count { it == "HALF_DAY" }
    val absentCount = editedStatuses.values.count { it == "ABSENT" }
    val leaveCount = editedStatuses.values.count { it == "LEAVE" }

    Scaffold(
        containerColor = BackgroundLight,
        bottomBar = {
            if (!isLoading && attendanceList.isNotEmpty()) {
                Surface(color = SurfaceWhite, shadowElevation = 6.dp) {
                    Box(
                        modifier = Modifier
                            .fillMaxWidth()
                            .navigationBarsPadding()
                            .padding(horizontal = 16.dp, vertical = 12.dp)
                    ) {
                        Button(
                            onClick = {
                                if (isSaving) return@Button
                                isSaving = true
                                scope.launch {
                                    try {
                                        val recs = attendanceList.map {
                                            AttendanceRecordInput(
                                                staffId = it.staffId,
                                                status = editedStatuses[it.staffId] ?: "PRESENT"
                                            )
                                        }
                                        val resp = RetrofitClient.apiService.saveStaffAttendance(
                                            SaveAttendanceRequest(attendanceDate = selectedDate, records = recs)
                                        )
                                        if (resp.isSuccessful && resp.body()?.status == "success") {
                                            Toast.makeText(context, "Attendance saved for $selectedDate!", Toast.LENGTH_SHORT).show()
                                            loadAttendance(selectedDate)
                                        } else {
                                            Toast.makeText(context, "Failed to save attendance (${resp.code()})", Toast.LENGTH_SHORT).show()
                                        }
                                    } catch (e: Exception) {
                                        Toast.makeText(context, e.localizedMessage ?: "Network error", Toast.LENGTH_SHORT).show()
                                    } finally {
                                        isSaving = false
                                    }
                                }
                            },
                            enabled = !isSaving,
                            colors = ButtonDefaults.buttonColors(containerColor = StatusGreen),
                            shape = RoundedCornerShape(12.dp),
                            modifier = Modifier
                                .fillMaxWidth()
                                .height(48.dp)
                        ) {
                            Icon(Icons.Default.Check, contentDescription = null, tint = Color.White, modifier = Modifier.size(18.dp))
                            Spacer(modifier = Modifier.width(8.dp))
                            Text(
                                text = if (isSaving) "Saving Attendance..." else "Save Daily Attendance",
                                color = Color.White,
                                fontWeight = FontWeight.Bold,
                                fontSize = 14.5.sp
                            )
                        }
                    }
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
                title = "Staff Attendance",
                subtitle = "Mark Daily Present, Half Day & Leave",
                onBackClick = onBackClick
            ) {
                IconButton(onClick = { loadAttendance(selectedDate) }) {
                    Icon(Icons.Default.Refresh, contentDescription = "Refresh", tint = Color.White)
                }
            }

            // Date Picker + Live Summary Strip
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(horizontal = 16.dp, vertical = 10.dp),
                horizontalArrangement = Arrangement.SpaceBetween,
                verticalAlignment = Alignment.CenterVertically
            ) {
                Surface(
                    shape = RoundedCornerShape(10.dp),
                    color = SurfaceWhite,
                    border = BorderStroke(1.dp, LightBorder),
                    modifier = Modifier.clickable {
                        val cal = Calendar.getInstance()
                        DatePickerDialog(
                            context,
                            { _, y, m, d ->
                                cal.set(y, m, d)
                                selectedDate = dbDateFormat.format(cal.time)
                                loadAttendance(selectedDate)
                            },
                            cal.get(Calendar.YEAR),
                            cal.get(Calendar.MONTH),
                            cal.get(Calendar.DAY_OF_MONTH)
                        ).show()
                    }
                ) {
                    Row(
                        modifier = Modifier.padding(horizontal = 12.dp, vertical = 8.dp),
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        Icon(Icons.Default.CalendarToday, contentDescription = null, tint = RoyalBlue, modifier = Modifier.size(16.dp))
                        Spacer(modifier = Modifier.width(8.dp))
                        Text(text = selectedDate, fontWeight = FontWeight.Bold, fontSize = 13.5.sp, color = DarkNavy)
                    }
                }

                Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    MiniCountBadge("P: $presentCount", StatusGreen)
                    MiniCountBadge("HD: $halfCount", StatusAmber)
                    MiniCountBadge("A: $absentCount", StatusRed)
                    if (leaveCount > 0) MiniCountBadge("L: $leaveCount", RoyalBlue)
                }
            }

            if (isLoading) {
                Box(modifier = Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                    CircularProgressIndicator(color = RoyalBlue)
                }
            } else if (attendanceList.isEmpty()) {
                Box(modifier = Modifier.fillMaxSize().padding(24.dp), contentAlignment = Alignment.Center) {
                    Text("No active staff found. Add staff in Manage Staff first.", color = TextSecondary, fontSize = 13.sp)
                }
            } else {
                LazyColumn(
                    modifier = Modifier.fillMaxSize(),
                    contentPadding = PaddingValues(horizontal = 16.dp, vertical = 6.dp),
                    verticalArrangement = Arrangement.spacedBy(10.dp)
                ) {
                    items(attendanceList, key = { it.staffId }) { item ->
                        val curStatus = editedStatuses[item.staffId] ?: "PRESENT"
                        Card(
                            shape = RoundedCornerShape(14.dp),
                            colors = CardDefaults.cardColors(containerColor = SurfaceWhite),
                            border = BorderStroke(1.dp, LightBorder)
                        ) {
                            Column(
                                modifier = Modifier
                                    .fillMaxWidth()
                                    .padding(12.dp),
                                verticalArrangement = Arrangement.spacedBy(10.dp)
                            ) {
                                Row(
                                    modifier = Modifier.fillMaxWidth(),
                                    horizontalArrangement = Arrangement.SpaceBetween,
                                    verticalAlignment = Alignment.CenterVertically
                                ) {
                                    Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.weight(1f)) {
                                        Box(
                                            modifier = Modifier
                                                .size(36.dp)
                                                .clip(CircleShape)
                                                .background(AvatarGoldBg),
                                            contentAlignment = Alignment.Center
                                        ) {
                                            Text(
                                                text = item.staffName.firstOrNull()?.uppercase() ?: "S",
                                                color = AvatarGoldText,
                                                fontWeight = FontWeight.Bold,
                                                fontSize = 15.sp
                                            )
                                        }
                                        Spacer(modifier = Modifier.width(10.dp))
                                        Column {
                                            Text(item.staffName, fontWeight = FontWeight.Bold, fontSize = 14.5.sp, color = DarkNavy)
                                            Text(item.designation, fontSize = 11.5.sp, color = TextSecondary)
                                        }
                                    }
                                    if (item.status == "UNMARKED") {
                                        Surface(shape = RoundedCornerShape(6.dp), color = Color(0xFFFEF3C7)) {
                                            Text("Unmarked", fontSize = 10.sp, fontWeight = FontWeight.Bold, color = StatusAmber, modifier = Modifier.padding(horizontal = 6.dp, vertical = 2.dp))
                                        }
                                    } else {
                                        Surface(shape = RoundedCornerShape(6.dp), color = StatusGreenLight) {
                                            Text("Saved", fontSize = 10.sp, fontWeight = FontWeight.Bold, color = StatusGreen, modifier = Modifier.padding(horizontal = 6.dp, vertical = 2.dp))
                                        }
                                    }
                                }

                                Row(
                                    modifier = Modifier.fillMaxWidth(),
                                    horizontalArrangement = Arrangement.spacedBy(6.dp)
                                ) {
                                    listOf(
                                        "PRESENT" to "Present",
                                        "HALF_DAY" to "Half Day",
                                        "ABSENT" to "Absent",
                                        "LEAVE" to "Leave"
                                    ).forEach { (code, label) ->
                                        val selected = curStatus == code
                                        val activeColor = when (code) {
                                            "PRESENT" -> StatusGreen
                                            "HALF_DAY" -> StatusAmber
                                            "ABSENT" -> StatusRed
                                            else -> RoyalBlue
                                        }
                                        Surface(
                                            shape = RoundedCornerShape(8.dp),
                                            color = if (selected) activeColor.copy(alpha = 0.14f) else SecondarySurface,
                                            border = BorderStroke(1.dp, if (selected) activeColor else LightBorder),
                                            modifier = Modifier
                                                .weight(1f)
                                                .clickable {
                                                    editedStatuses = editedStatuses.toMutableMap().apply { put(item.staffId, code) }
                                                }
                                        ) {
                                            Box(contentAlignment = Alignment.Center, modifier = Modifier.padding(vertical = 8.dp)) {
                                                Text(
                                                    text = label,
                                                    fontSize = 11.sp,
                                                    fontWeight = if (selected) FontWeight.Bold else FontWeight.Medium,
                                                    color = if (selected) activeColor else TextSecondary,
                                                    maxLines = 1,
                                                    overflow = TextOverflow.Ellipsis
                                                )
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
}

@Composable
private fun MiniCountBadge(text: String, color: Color) {
    Surface(
        shape = RoundedCornerShape(6.dp),
        color = color.copy(alpha = 0.12f)
    ) {
        Text(
            text = text,
            fontSize = 11.sp,
            fontWeight = FontWeight.Bold,
            color = color,
            modifier = Modifier.padding(horizontal = 7.dp, vertical = 4.dp)
        )
    }
}
