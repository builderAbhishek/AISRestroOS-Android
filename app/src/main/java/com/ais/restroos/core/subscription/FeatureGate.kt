package com.ais.restroos.core.subscription

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.WorkspacePremium
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.window.Dialog
import com.ais.restroos.core.theme.DarkNavy
import com.ais.restroos.core.theme.RoyalBlue
import com.ais.restroos.core.theme.SaffronPrimary
import com.ais.restroos.core.theme.TextSecondary
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import org.json.JSONObject

enum class AppFeature(
    val key: String,
    val title: String,
    val description: String
) {
    POS_ORDERS("pos_orders", "POS Orders & Billing", "Create, hold, edit and complete dine-in & takeaway orders."),
    KOT_PRINTING("kot_printing", "KOT Printing", "Print Kitchen Order Tickets and add-on KOTs."),
    BILL_PRINTING("bill_printing", "Bill / Receipt Printing", "Print customer thermal bills & tax invoices."),
    MENU_MANAGEMENT("menu_management", "Menu Management", "Add, edit and manage dishes & categories."),
    ITEM_REPORTS("item_reports", "Item Reports", "View item-wise sales quantity & revenue analytics."),
    ORDER_REPORTS("order_reports", "Order Reports", "View closed, on-hold and all order history."),
    DAILY_HISAAB("daily_hisaab", "Daily Hisaab & Expenses", "Track daily raw material purchases & expense reports."),
    UDHAAR_KHATA("udhaar_khata", "Udhaar Khata", "Manage customer credit ledger & WhatsApp reminders."),
    DIGITAL_QR_MENU("digital_qr_menu", "Digital QR Menu", "Generate, print and share your live table QR menu."),
    STOCK_SUMMARY("stock_summary", "Stock Summary & Inventory", "Track stock levels and inventory movements."),
    INSIGHTS("insights", "Business Insights", "View peak hours, channel breakdown & profit trends."),
    MANAGE_STAFF("manage_staff", "Manage Staff", "Add and manage cashier & captain staff accounts."),
    REGULAR_CUSTOMERS("regular_customers", "Regular Customers CRM", "Maintain your regular customer directory."),
    RECEIPT_SETTINGS("receipt_settings", "Custom Receipt Settings", "Customize receipt header, footer, font & QR code."),
    WHATSAPP_MARKETING("whatsapp_marketing", "WhatsApp Bulk Marketing", "Send approved WhatsApp template campaigns via Meta Cloud API."),
    WIFI_QR("wifi_qr", "Wi-Fi QR & Credentials", "Upload your restaurant Wi-Fi QR code, SSID & password."),
    STAFF_ATTENDANCE("staff_attendance", "Staff Attendance & Salary", "Manage daily staff attendance, cash advances & monthly salary.")
}

object FeatureGateManager {

    private val _featureFlags = MutableStateFlow<Map<String, Boolean>>(emptyMap())
    val featureFlags: StateFlow<Map<String, Boolean>> = _featureFlags.asStateFlow()

    private val _currentPlanName = MutableStateFlow("Current Plan")
    val currentPlanName: StateFlow<String> = _currentPlanName.asStateFlow()

    fun updateFromSubscription(planName: String, flags: Map<String, Boolean>?) {
        if (planName.isNotBlank()) {
            _currentPlanName.value = planName
        }
        if (flags != null && flags.isNotEmpty()) {
            _featureFlags.value = flags
        }
    }

    fun updateFromJson(planName: String, json: String?) {
        if (planName.isNotBlank()) {
            _currentPlanName.value = planName
        }
        if (json.isNullOrBlank()) return
        try {
            val obj = JSONObject(json)
            val map = mutableMapOf<String, Boolean>()
            val keys = obj.keys()
            while (keys.hasNext()) {
                val k = keys.next()
                map[k] = obj.optBoolean(k, false)
            }
            if (map.isNotEmpty()) {
                _featureFlags.value = map
            }
        } catch (_: Exception) { }
    }

    fun toJsonString(flags: Map<String, Boolean>): String {
        return try {
            val obj = JSONObject()
            flags.forEach { (k, v) -> obj.put(k, v) }
            obj.toString()
        } catch (_: Exception) {
            "{}"
        }
    }

    fun isEnabled(feature: AppFeature): Boolean {
        val current = _featureFlags.value
        if (current.isEmpty()) return false
        return current[feature.key] ?: false
    }

    fun reset() {
        _featureFlags.value = emptyMap()
        _currentPlanName.value = "Current Plan"
    }
}

@Composable
fun UpgradePlanDialog(
    feature: AppFeature,
    currentPlanName: String,
    onDismiss: () -> Unit,
    onViewPlans: () -> Unit
) {
    Dialog(onDismissRequest = onDismiss) {
        Surface(
            shape = RoundedCornerShape(20.dp),
            color = Color.White,
            tonalElevation = 8.dp
        ) {
            Column(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(24.dp),
                horizontalAlignment = Alignment.CenterHorizontally
            ) {
                Box(
                    modifier = Modifier
                        .size(64.dp)
                        .clip(CircleShape)
                        .background(SaffronPrimary.copy(alpha = 0.14f)),
                    contentAlignment = Alignment.Center
                ) {
                    Icon(
                        imageVector = Icons.Default.WorkspacePremium,
                        contentDescription = "Premium Feature",
                        tint = SaffronPrimary,
                        modifier = Modifier.size(34.dp)
                    )
                }

                Spacer(modifier = Modifier.height(14.dp))

                Text(
                    text = "Upgrade Your Plan",
                    style = MaterialTheme.typography.titleLarge.copy(
                        fontWeight = FontWeight.Bold,
                        color = DarkNavy,
                        fontSize = 20.sp
                    ),
                    textAlign = TextAlign.Center
                )

                Spacer(modifier = Modifier.height(8.dp))

                Text(
                    text = "${feature.title} is a premium feature not included in your \"$currentPlanName\".",
                    style = MaterialTheme.typography.bodyMedium.copy(
                        color = DarkNavy,
                        fontWeight = FontWeight.Medium,
                        fontSize = 14.sp
                    ),
                    textAlign = TextAlign.Center
                )

                Spacer(modifier = Modifier.height(6.dp))

                Text(
                    text = feature.description,
                    style = MaterialTheme.typography.bodySmall.copy(
                        color = TextSecondary,
                        fontSize = 12.5.sp
                    ),
                    textAlign = TextAlign.Center
                )

                Spacer(modifier = Modifier.height(20.dp))

                Button(
                    onClick = onViewPlans,
                    modifier = Modifier
                        .fillMaxWidth()
                        .height(46.dp),
                    shape = RoundedCornerShape(12.dp),
                    colors = ButtonDefaults.buttonColors(containerColor = RoyalBlue)
                ) {
                    Text(
                        text = "View Plans & Upgrade",
                        fontWeight = FontWeight.Bold,
                        fontSize = 14.sp,
                        color = Color.White
                    )
                }

                Spacer(modifier = Modifier.height(8.dp))

                OutlinedButton(
                    onClick = onDismiss,
                    modifier = Modifier
                        .fillMaxWidth()
                        .height(42.dp),
                    shape = RoundedCornerShape(12.dp)
                ) {
                    Text(
                        text = "Maybe Later",
                        fontWeight = FontWeight.SemiBold,
                        fontSize = 13.5.sp,
                        color = TextSecondary
                    )
                }
            }
        }
    }
}
