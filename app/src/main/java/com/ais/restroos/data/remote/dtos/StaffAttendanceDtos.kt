package com.ais.restroos.data.remote.dtos

import com.google.gson.annotations.SerializedName

data class StaffAttendanceItemDto(
    @SerializedName("staff_id") val staffId: String = "",
    @SerializedName("staff_name") val staffName: String = "",
    @SerializedName("designation") val designation: String = "",
    @SerializedName("monthly_salary") val monthlySalary: Double = 0.0,
    @SerializedName("attendance_date") val attendanceDate: String = "",
    @SerializedName("status") val status: String = "UNMARKED",
    @SerializedName("note") val note: String = ""
)

data class AttendanceRecordInput(
    @SerializedName("staff_id") val staffId: String,
    @SerializedName("status") val status: String,
    @SerializedName("note") val note: String = ""
)

data class SaveAttendanceRequest(
    @SerializedName("attendance_date") val attendanceDate: String,
    @SerializedName("records") val records: List<AttendanceRecordInput>
)

data class StaffAdvanceDto(
    @SerializedName("id") val id: String = "",
    @SerializedName("staff_id") val staffId: String = "",
    @SerializedName("staff_name") val staffName: String = "",
    @SerializedName("entry_date") val entryDate: String = "",
    @SerializedName("amount") val amount: Double = 0.0,
    @SerializedName("entry_type") val entryType: String = "ADVANCE",
    @SerializedName("note") val note: String = ""
)

data class SaveAdvanceRequest(
    @SerializedName("staff_id") val staffId: String,
    @SerializedName("amount") val amount: Double,
    @SerializedName("entry_date") val entryDate: String,
    @SerializedName("entry_type") val entryType: String = "ADVANCE",
    @SerializedName("note") val note: String = ""
)

data class StaffSalarySummaryDto(
    @SerializedName("staff_id") val staffId: String = "",
    @SerializedName("staff_name") val staffName: String = "",
    @SerializedName("designation") val designation: String = "",
    @SerializedName("month") val month: String = "",
    @SerializedName("days_in_month") val daysInMonth: Int = 30,
    @SerializedName("monthly_salary") val monthlySalary: Double = 0.0,
    @SerializedName("present_days") val presentDays: Int = 0,
    @SerializedName("half_days") val halfDays: Int = 0,
    @SerializedName("absent_days") val absentDays: Int = 0,
    @SerializedName("leave_days") val leaveDays: Int = 0,
    @SerializedName("earned_salary") val earnedSalary: Double = 0.0,
    @SerializedName("total_advances") val totalAdvances: Double = 0.0,
    @SerializedName("net_payable") val netPayable: Double = 0.0
)
