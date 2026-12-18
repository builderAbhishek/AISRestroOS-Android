package com.ais.restroos.feature.settings

import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.filled.VerifiedUser
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.ais.restroos.BuildConfig
import com.ais.restroos.core.theme.BackgroundLight
import com.ais.restroos.core.theme.DarkNavy
import com.ais.restroos.core.theme.LightBorder
import com.ais.restroos.core.theme.RoyalBlue
import com.ais.restroos.core.theme.SurfaceWhite
import com.ais.restroos.core.theme.TextSecondary

@Composable
fun TermsAndConditionsScreen(
    onBackClick: () -> Unit,
    modifier: Modifier = Modifier
) {
    Column(
        modifier = modifier
            .fillMaxSize()
            .background(BackgroundLight)
    ) {
        // Dark Navy Header (matches More & Reports)
        Surface(
            modifier = Modifier.fillMaxWidth(),
            color = Color(0xFF0F172A),
            shape = RoundedCornerShape(bottomStart = 20.dp, bottomEnd = 20.dp)
        ) {
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(horizontal = 12.dp, vertical = 14.dp),
                verticalAlignment = Alignment.CenterVertically
            ) {
                IconButton(onClick = onBackClick) {
                    Icon(
                        imageVector = Icons.AutoMirrored.Filled.ArrowBack,
                        contentDescription = "Back",
                        tint = Color.White,
                        modifier = Modifier.size(24.dp)
                    )
                }

                Spacer(modifier = Modifier.width(6.dp))

                Column {
                    Text(
                        text = "Terms & Conditions",
                        style = MaterialTheme.typography.titleLarge.copy(
                            fontWeight = FontWeight.Bold,
                            fontSize = 19.sp,
                            color = Color.White
                        )
                    )
                    Text(
                        text = "Service Agreement, Privacy & Updates",
                        style = MaterialTheme.typography.bodySmall.copy(
                            fontSize = 11.5.sp,
                            color = Color(0xFF94A3B8)
                        )
                    )
                }
            }
        }

        Column(
            modifier = Modifier
                .fillMaxSize()
                .verticalScroll(rememberScrollState())
                .padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp)
        ) {
            // Summary Badge Card
            Card(
                modifier = Modifier.fillMaxWidth(),
                shape = RoundedCornerShape(14.dp),
                colors = CardDefaults.cardColors(containerColor = Color(0xFFEFF6FF)),
                border = BorderStroke(1.dp, RoyalBlue.copy(alpha = 0.25f))
            ) {
                Row(
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(14.dp),
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    Box(
                        modifier = Modifier
                            .size(40.dp)
                            .clip(CircleShape)
                            .background(RoyalBlue),
                        contentAlignment = Alignment.Center
                    ) {
                        Icon(
                            imageVector = Icons.Default.VerifiedUser,
                            contentDescription = null,
                            tint = Color.White,
                            modifier = Modifier.size(20.dp)
                        )
                    }
                    Spacer(modifier = Modifier.width(12.dp))
                    Column {
                        Text(
                            text = "AISRestroOS Legal & Policy",
                            fontWeight = FontWeight.Bold,
                            fontSize = 14.sp,
                            color = DarkNavy
                        )
                        Text(
                            text = "Effective: Dec 2026 • App v${BuildConfig.VERSION_NAME} • Alag Innovative Solutions",
                            fontSize = 11.5.sp,
                            color = TextSecondary
                        )
                    }
                }
            }

            TermsSectionCard(
                number = "1",
                title = "Acceptance & Software License",
                body = "By signing in or using AISRestroOS, you agree to these Terms & Conditions. AISRestroOS is licensed (not sold) by Alag Innovative Solutions to authorized restaurants, cafes, and food businesses for POS billing, KOT printing, inventory, staff attendance, and reporting."
            )

            TermsSectionCard(
                number = "2",
                title = "Subscriptions, Plans & Renewals",
                body = "Features such as WhatsApp Marketing, WiFi QR credentials, Staff Attendance & Salary, and multi-staff access depend on your active subscription plan. Trial or expired accounts may have restricted access until renewed. Plan pricing and included modules may be updated with prior notice."
            )

            TermsSectionCard(
                number = "3",
                title = "Data Ownership, Privacy & Security",
                body = "All restaurant data—including menus, bills, expenses, Udhaar Khata records, staff attendance, and customer phone numbers—belongs solely to your business. Data is transmitted over encrypted HTTPS connections and stored securely for your operational use. We do not sell your business or customer data to third parties."
            )

            TermsSectionCard(
                number = "4",
                title = "Account & Data Deletion (Play Store Policy)",
                body = "Restaurant owners may request permanent deletion of their account and associated business data at any time by contacting support@alaginnosol.in or +91 89177 38295 from their registered owner credentials. Verified deletion requests are processed within 7 business days, subject to statutory tax/billing retention rules."
            )

            TermsSectionCard(
                number = "5",
                title = "WhatsApp Marketing & Customer Consent",
                body = "If your plan includes WhatsApp Marketing, you are solely responsible for obtaining prior customer consent and complying with Meta WhatsApp Business Platform policies and applicable anti-spam laws when sending approved template messages."
            )

            TermsSectionCard(
                number = "6",
                title = "Permissions & Hardware Usage",
                body = "AISRestroOS requests Internet access for cloud sync, Bluetooth permissions solely to discover and print on 58mm/80mm ESC/POS thermal printers, and Notification permissions for order alerts. Permissions are used strictly for stated app functionality."
            )

            TermsSectionCard(
                number = "7",
                title = "Future Updates & Service Changes",
                body = "We may release app updates via Google Play Store to add features, improve security, fix bugs, or comply with regulatory requirements. Continued use of AISRestroOS after updates constitutes acceptance of the updated terms."
            )

            TermsSectionCard(
                number = "8",
                title = "Limitation of Liability & Contact",
                body = "While we strive for uninterrupted availability, AISRestroOS is provided on an 'as-is' basis and is not liable for indirect losses caused by internet outages, printer hardware faults, or incorrect tax/menu entries by users.\n\nSupport & Grievance Contact:\nAlag Innovative Solutions\nEmail: support@alaginnosol.in\nPhone / WhatsApp: +91 89177 38295"
            )

            Spacer(modifier = Modifier.height(12.dp))
        }
    }
}

@Composable
private fun TermsSectionCard(
    number: String,
    title: String,
    body: String
) {
    Card(
        modifier = Modifier.fillMaxWidth(),
        shape = RoundedCornerShape(12.dp),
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
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(8.dp)
            ) {
                Box(
                    modifier = Modifier
                        .size(24.dp)
                        .clip(CircleShape)
                        .background(RoyalBlue.copy(alpha = 0.12f)),
                    contentAlignment = Alignment.Center
                ) {
                    Text(
                        text = number,
                        fontWeight = FontWeight.Bold,
                        fontSize = 12.sp,
                        color = RoyalBlue
                    )
                }
                Text(
                    text = title,
                    fontWeight = FontWeight.Bold,
                    fontSize = 14.sp,
                    color = DarkNavy
                )
            }
            HorizontalDivider(color = Color(0xFFF1F5F9))
            Text(
                text = body,
                fontSize = 12.5.sp,
                color = TextSecondary,
                lineHeight = 18.5.sp
            )
        }
    }
}
