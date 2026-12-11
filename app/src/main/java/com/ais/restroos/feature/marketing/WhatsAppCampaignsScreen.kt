package com.ais.restroos.feature.marketing

import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.filled.Campaign
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.ais.restroos.core.theme.*
import com.ais.restroos.data.remote.RetrofitClient
import com.ais.restroos.data.remote.dtos.WhatsAppCampaignDto
import kotlinx.coroutines.launch

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun WhatsAppCampaignsScreen(
    onBackClick: () -> Unit
) {
    val scope = rememberCoroutineScope()
    var isLoading by remember { mutableStateOf(true) }
    var campaigns by remember { mutableStateOf<List<WhatsAppCampaignDto>>(emptyList()) }
    var errorMessage by remember { mutableStateOf<String?>(null) }

    fun loadCampaigns() {
        scope.launch {
            isLoading = true
            errorMessage = null
            try {
                val resp = RetrofitClient.apiService.getWhatsAppCampaigns()
                if (resp.isSuccessful && resp.body()?.status == "success") {
                    campaigns = resp.body()?.data ?: emptyList()
                } else {
                    errorMessage = "Could not load campaigns (${resp.code()})"
                }
            } catch (e: Exception) {
                errorMessage = e.localizedMessage ?: "Network error"
            } finally {
                isLoading = false
            }
        }
    }

    LaunchedEffect(Unit) {
        loadCampaigns()
    }

    Scaffold(
        containerColor = BackgroundLight,
        topBar = {
            com.ais.restroos.core.components.DarkNavyHeaderBar(
                title = "WhatsApp Campaigns",
                subtitle = "${campaigns.size} total campaigns",
                onBackClick = onBackClick
            ) {
                IconButton(onClick = { loadCampaigns() }) {
                    Icon(
                        imageVector = Icons.Default.Refresh,
                        contentDescription = "Refresh",
                        tint = Color.White
                    )
                }
            }
        }
    ) { paddingValues ->
        if (isLoading) {
            Box(
                modifier = Modifier
                    .fillMaxSize()
                    .padding(paddingValues),
                contentAlignment = Alignment.Center
            ) {
                CircularProgressIndicator(color = WhatsAppGreen)
            }
            return@Scaffold
        }

        LazyColumn(
            modifier = Modifier
                .fillMaxSize()
                .padding(paddingValues),
            contentPadding = PaddingValues(16.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp)
        ) {
            if (errorMessage != null) {
                item {
                    Card(
                        shape = RoundedCornerShape(12.dp),
                        colors = CardDefaults.cardColors(containerColor = StatusRedLight),
                        border = BorderStroke(1.dp, StatusRed.copy(alpha = 0.3f))
                    ) {
                        Text(
                            text = errorMessage!!,
                            color = StatusRed,
                            fontSize = 13.sp,
                            modifier = Modifier.padding(14.dp)
                        )
                    }
                }
            }

            if (campaigns.isEmpty() && errorMessage == null) {
                item {
                    Card(
                        shape = RoundedCornerShape(16.dp),
                        colors = CardDefaults.cardColors(containerColor = SurfaceWhite),
                        border = BorderStroke(1.dp, LightBorder)
                    ) {
                        Column(
                            modifier = Modifier
                                .fillMaxWidth()
                                .padding(24.dp),
                            horizontalAlignment = Alignment.CenterHorizontally,
                            verticalArrangement = Arrangement.spacedBy(8.dp)
                        ) {
                            Icon(
                                imageVector = Icons.Default.Campaign,
                                contentDescription = null,
                                tint = WhatsAppGreen,
                                modifier = Modifier.size(36.dp)
                            )
                            Text(
                                text = "No WhatsApp Campaigns Yet",
                                fontWeight = FontWeight.Bold,
                                fontSize = 15.sp,
                                color = DarkNavy
                            )
                            Text(
                                text = "Send your first approved template campaign from the WhatsApp Marketing screen.",
                                fontSize = 12.5.sp,
                                color = TextSecondary
                            )
                        }
                    }
                }
            } else {
                items(campaigns, key = { it.id }) { cmp ->
                    val badgeColor = when (cmp.status) {
                        "COMPLETED" -> StatusGreen
                        "PROCESSING" -> StatusAmber
                        else -> StatusRed
                    }
                    Card(
                        shape = RoundedCornerShape(16.dp),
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
                                Column(modifier = Modifier.weight(1f)) {
                                    Text(
                                        text = cmp.campaignName,
                                        fontWeight = FontWeight.Bold,
                                        fontSize = 14.5.sp,
                                        color = DarkNavy,
                                        maxLines = 1,
                                        overflow = TextOverflow.Ellipsis
                                    )
                                    Text(
                                        text = "Template: ${cmp.templateName} (${cmp.languageCode})",
                                        fontSize = 11.sp,
                                        color = TextSecondary
                                    )
                                }
                                Surface(
                                    shape = RoundedCornerShape(8.dp),
                                    color = badgeColor.copy(alpha = 0.12f)
                                ) {
                                    Text(
                                        text = cmp.status,
                                        color = badgeColor,
                                        fontSize = 10.5.sp,
                                        fontWeight = FontWeight.Bold,
                                        modifier = Modifier.padding(horizontal = 8.dp, vertical = 3.dp)
                                    )
                                }
                            }

                            if (cmp.offerMessage.isNotBlank()) {
                                Text(
                                    text = cmp.offerMessage,
                                    fontSize = 12.5.sp,
                                    color = TextSecondary,
                                    maxLines = 3,
                                    overflow = TextOverflow.Ellipsis
                                )
                            }

                            if (cmp.lastError.isNotBlank()) {
                                Surface(
                                    shape = RoundedCornerShape(8.dp),
                                    color = StatusRedLight
                                ) {
                                    Text(
                                        text = "Error: ${cmp.lastError}",
                                        fontSize = 11.5.sp,
                                        color = StatusRed,
                                        maxLines = 3,
                                        overflow = TextOverflow.Ellipsis,
                                        modifier = Modifier
                                            .fillMaxWidth()
                                            .padding(horizontal = 10.dp, vertical = 6.dp)
                                    )
                                }
                            }

                            Row(
                                modifier = Modifier.fillMaxWidth(),
                                horizontalArrangement = Arrangement.SpaceBetween,
                                verticalAlignment = Alignment.CenterVertically
                            ) {
                                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                    Surface(shape = RoundedCornerShape(6.dp), color = SecondarySurface) {
                                        Text(
                                            text = "Sent ${cmp.sentCount}/${cmp.totalRecipients}",
                                            fontSize = 11.sp,
                                            fontWeight = FontWeight.SemiBold,
                                            color = DarkNavy,
                                            modifier = Modifier.padding(horizontal = 8.dp, vertical = 4.dp)
                                        )
                                    }
                                    if (cmp.failedCount > 0) {
                                        Surface(shape = RoundedCornerShape(6.dp), color = StatusRedLight) {
                                            Text(
                                                text = "Failed ${cmp.failedCount}",
                                                fontSize = 11.sp,
                                                fontWeight = FontWeight.SemiBold,
                                                color = StatusRed,
                                                modifier = Modifier.padding(horizontal = 8.dp, vertical = 4.dp)
                                            )
                                        }
                                    }
                                    Surface(shape = RoundedCornerShape(6.dp), color = SecondarySurface) {
                                        Text(
                                            text = cmp.audienceType,
                                            fontSize = 11.sp,
                                            color = TextSecondary,
                                            modifier = Modifier.padding(horizontal = 8.dp, vertical = 4.dp)
                                        )
                                    }
                                }

                                if (cmp.status == "PROCESSING") {
                                    TextButton(
                                        onClick = {
                                            scope.launch {
                                                try {
                                                    RetrofitClient.apiService.processWhatsAppCampaignBatch(cmp.id)
                                                    loadCampaigns()
                                                } catch (_: Exception) {}
                                            }
                                        },
                                        contentPadding = PaddingValues(horizontal = 8.dp, vertical = 0.dp)
                                    ) {
                                        Text("Send Next Batch", fontSize = 11.5.sp, color = WhatsAppGreen, fontWeight = FontWeight.Bold)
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
