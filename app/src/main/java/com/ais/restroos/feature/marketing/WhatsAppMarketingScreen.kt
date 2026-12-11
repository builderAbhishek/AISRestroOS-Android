package com.ais.restroos.feature.marketing

import android.widget.Toast
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.automirrored.filled.Send
import androidx.compose.material.icons.filled.Campaign
import androidx.compose.material.icons.filled.CheckCircle
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.DoneAll
import androidx.compose.material.icons.filled.Group
import androidx.compose.material.icons.filled.History
import androidx.compose.material.icons.filled.Key
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material.icons.filled.Settings
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import com.ais.restroos.core.theme.*
import com.ais.restroos.data.remote.RetrofitClient
import com.ais.restroos.data.remote.dtos.*
import kotlinx.coroutines.async
import kotlinx.coroutines.coroutineScope
import kotlinx.coroutines.launch
import androidx.compose.animation.core.RepeatMode
import androidx.compose.animation.core.animateFloat
import androidx.compose.animation.core.infiniteRepeatable
import androidx.compose.animation.core.rememberInfiniteTransition
import androidx.compose.animation.core.tween
import org.json.JSONObject

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun WhatsAppMarketingScreen(
    onBackClick: () -> Unit,
    onNavigateToCampaigns: () -> Unit = {}
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()

    var isLoading by remember { mutableStateOf(true) }
    var config by remember { mutableStateOf(WhatsAppConfigDto()) }
    var templates by remember { mutableStateOf<List<WhatsAppTemplateDto>>(emptyList()) }
    var totalCampaignsCount by remember { mutableStateOf(0) }

    // Setup / Config Popup states
    var showSetupDialog by remember { mutableStateOf(false) }
    var hasAutoOpenedSetup by remember { mutableStateOf(false) }
    var phoneNumberId by remember { mutableStateOf("") }
    var wabaId by remember { mutableStateOf("") }
    var accessToken by remember { mutableStateOf("") }
    var countryCode by remember { mutableStateOf("91") }
    var isApiActive by remember { mutableStateOf(true) }
    var isSavingConfig by remember { mutableStateOf(false) }
    var isTestingApi by remember { mutableStateOf(false) }
    var isLoadingTemplates by remember { mutableStateOf(false) }

    // Template-driven Campaign Compose states
    var campaignName by remember { mutableStateOf("") }
    var selectedTemplate by remember { mutableStateOf<WhatsAppTemplateDto?>(null) }
    var templateName by remember { mutableStateOf("") }
    var languageCode by remember { mutableStateOf("en") }
    var paramValues by remember { mutableStateOf<Map<String, String>>(emptyMap()) }
    var autoFillCustomerName by remember { mutableStateOf(true) }
    var audienceType by remember { mutableStateOf("ALL") } // ALL, REGULAR, TEST_SINGLE
    var testPhone by remember { mutableStateOf("") }
    var isSending by remember { mutableStateOf(false) }
    var statusBanner by remember { mutableStateOf<Pair<Boolean, String>?>(null) }

    fun extractErrorMessage(errBody: String?, fallback: String): String {
        if (errBody.isNullOrBlank()) return fallback
        return try {
            JSONObject(errBody).optString("message", fallback).ifBlank { fallback }
        } catch (_: Exception) {
            fallback
        }
    }

    fun selectTemplate(tpl: WhatsAppTemplateDto) {
        selectedTemplate = tpl
        templateName = tpl.name
        languageCode = tpl.language
        if (campaignName.isBlank()) {
            campaignName = tpl.name.replace('_', ' ').replaceFirstChar { it.uppercase() }
        }
        val initialMap = mutableMapOf<String, String>()
        tpl.paramNames.forEach { varName ->
            if (varName.equals("name", ignoreCase = true) || varName.equals("customer_name", ignoreCase = true)) {
                initialMap[varName] = if (autoFillCustomerName) "__AUTO_CUSTOMER_NAME__" else ""
            } else {
                initialMap[varName] = paramValues[varName] ?: ""
            }
        }
        paramValues = initialMap
    }

    fun syncTemplates() {
        scope.launch {
            isLoadingTemplates = true
            try {
                val resp = RetrofitClient.apiService.getWhatsAppTemplates()
                if (resp.isSuccessful && resp.body()?.status == "success") {
                    val loaded = resp.body()?.data ?: emptyList()
                    templates = loaded
                    if (loaded.isNotEmpty() && selectedTemplate == null) {
                        selectTemplate(loaded.first())
                    } else if (loaded.isEmpty()) {
                        Toast.makeText(context, "No approved templates found (check WABA ID in API Keys)", Toast.LENGTH_SHORT).show()
                    }
                } else {
                    val err = extractErrorMessage(resp.errorBody()?.string(), "Failed to load templates")
                    statusBanner = false to err
                }
            } catch (e: Exception) {
                statusBanner = false to (e.localizedMessage ?: "Error loading templates")
            } finally {
                isLoadingTemplates = false
            }
        }
    }

    fun loadAll() {
        scope.launch {
            isLoading = true
            try {
                coroutineScope {
                    val cfgDeferred = async { RetrofitClient.apiService.getWhatsAppConfig() }
                    val cmpDeferred = async { RetrofitClient.apiService.getWhatsAppCampaigns() }
                    val tplDeferred = async {
                        try { RetrofitClient.apiService.getWhatsAppTemplates() } catch (_: Exception) { null }
                    }

                    val cfgResp = cfgDeferred.await()
                    if (cfgResp.isSuccessful && cfgResp.body()?.status == "success") {
                        cfgResp.body()?.data?.let { cfg ->
                            config = cfg
                            phoneNumberId = cfg.phoneNumberId
                            wabaId = cfg.wabaId
                            countryCode = cfg.defaultCountryCode.ifBlank { "91" }
                            isApiActive = cfg.isActive
                            if (!cfg.isConfigured && !hasAutoOpenedSetup) {
                                hasAutoOpenedSetup = true
                                showSetupDialog = true
                            }
                        }
                    }

                    val cmpResp = cmpDeferred.await()
                    if (cmpResp.isSuccessful && cmpResp.body()?.status == "success") {
                        totalCampaignsCount = cmpResp.body()?.data?.size ?: 0
                    }

                    val tplResp = tplDeferred.await()
                    if (tplResp != null && tplResp.isSuccessful && tplResp.body()?.status == "success") {
                        val loaded = tplResp.body()?.data ?: emptyList()
                        templates = loaded
                        if (loaded.isNotEmpty() && selectedTemplate == null) {
                            selectTemplate(loaded.first())
                        }
                    }
                }
            } catch (e: Exception) {
                statusBanner = false to "Failed to load WhatsApp data: ${e.localizedMessage ?: "Network error"}"
            } finally {
                isLoading = false
            }
        }
    }

    LaunchedEffect(Unit) {
        loadAll()
    }

    fun buildRenderedPreview(): String {
        val rawBody = selectedTemplate?.bodyText?.takeIf { it.isNotBlank() }
            ?: "Select an approved Meta template above to preview the exact message."
        var rendered = rawBody
        val vars = selectedTemplate?.paramNames ?: emptyList()
        vars.forEach { varName ->
            val rawVal = paramValues[varName].orEmpty()
            val displayVal = when {
                rawVal == "__AUTO_CUSTOMER_NAME__" -> "Rahul (Customer Name)"
                rawVal.isBlank() -> "{{$varName}}"
                else -> rawVal
            }
            rendered = rendered.replace("{{$varName}}", displayVal)
        }
        return rendered
    }

    // --- POPUP DIALOG FOR META CLOUD API KEYS ---
    if (showSetupDialog) {
        Dialog(
            onDismissRequest = { showSetupDialog = false },
            properties = DialogProperties(usePlatformDefaultWidth = false)
        ) {
            Surface(
                modifier = Modifier
                    .fillMaxWidth(0.92f)
                    .wrapContentHeight(),
                shape = RoundedCornerShape(22.dp),
                color = SurfaceWhite,
                tonalElevation = 8.dp
            ) {
                Column(
                    modifier = Modifier
                        .fillMaxWidth()
                        .verticalScroll(rememberScrollState())
                        .padding(20.dp),
                    verticalArrangement = Arrangement.spacedBy(12.dp)
                ) {
                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.SpaceBetween,
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Box(
                                modifier = Modifier
                                    .size(38.dp)
                                    .clip(RoundedCornerShape(10.dp))
                                    .background(WhatsAppCardBg),
                                contentAlignment = Alignment.Center
                            ) {
                                Icon(
                                    imageVector = Icons.Default.Key,
                                    contentDescription = null,
                                    tint = WhatsAppGreen,
                                    modifier = Modifier.size(20.dp)
                                )
                            }
                            Spacer(modifier = Modifier.width(10.dp))
                            Column {
                                Text(
                                    text = "Meta Cloud API Keys",
                                    fontWeight = FontWeight.Bold,
                                    fontSize = 16.sp,
                                    color = DarkNavy
                                )
                                Text(
                                    text = "Configure your WhatsApp Business API",
                                    fontSize = 11.5.sp,
                                    color = TextSecondary
                                )
                            }
                        }

                        IconButton(
                            onClick = { showSetupDialog = false },
                            modifier = Modifier.size(32.dp)
                        ) {
                            Icon(Icons.Default.Close, contentDescription = "Close", tint = TextSecondary)
                        }
                    }

                    HorizontalDivider(color = LightBorder)

                    Row(
                        modifier = Modifier
                            .fillMaxWidth()
                            .clip(RoundedCornerShape(12.dp))
                            .background(SecondarySurface)
                            .padding(horizontal = 12.dp, vertical = 8.dp),
                        horizontalArrangement = Arrangement.SpaceBetween,
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        Column {
                            Text(
                                text = "Enable WhatsApp Marketing",
                                fontWeight = FontWeight.SemiBold,
                                fontSize = 13.sp,
                                color = DarkNavy
                            )
                            Text(
                                text = if (isApiActive) "Active & ready to send" else "Paused",
                                fontSize = 11.sp,
                                color = if (isApiActive) StatusGreen else TextSecondary
                            )
                        }
                        Switch(
                            checked = isApiActive,
                            onCheckedChange = { isApiActive = it },
                            colors = SwitchDefaults.colors(
                                checkedThumbColor = Color.White,
                                checkedTrackColor = WhatsAppGreen
                            )
                        )
                    }

                    OutlinedTextField(
                        value = phoneNumberId,
                        onValueChange = { phoneNumberId = it },
                        label = { Text("Phone Number ID *") },
                        singleLine = true,
                        shape = RoundedCornerShape(12.dp),
                        modifier = Modifier.fillMaxWidth(),
                        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number)
                    )

                    OutlinedTextField(
                        value = wabaId,
                        onValueChange = { wabaId = it },
                        label = { Text("WABA ID (Required to Load Templates) *") },
                        singleLine = true,
                        shape = RoundedCornerShape(12.dp),
                        modifier = Modifier.fillMaxWidth(),
                        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number)
                    )

                    OutlinedTextField(
                        value = accessToken,
                        onValueChange = { accessToken = it },
                        label = {
                            Text(
                                if (config.hasAccessToken)
                                    "Access Token (Saved: ${config.tokenPreview})"
                                else
                                    "Meta Permanent Access Token *"
                            )
                        },
                        placeholder = { Text("Leave blank to keep existing token") },
                        singleLine = true,
                        shape = RoundedCornerShape(12.dp),
                        visualTransformation = PasswordVisualTransformation(),
                        modifier = Modifier.fillMaxWidth()
                    )

                    OutlinedTextField(
                        value = countryCode,
                        onValueChange = { countryCode = it.filter { ch -> ch.isDigit() } },
                        label = { Text("Default Country Code (e.g. 91)") },
                        singleLine = true,
                        shape = RoundedCornerShape(12.dp),
                        modifier = Modifier.fillMaxWidth(),
                        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number)
                    )

                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.spacedBy(10.dp)
                    ) {
                        OutlinedButton(
                            onClick = {
                                scope.launch {
                                    isTestingApi = true
                                    try {
                                        val resp = RetrofitClient.apiService.testWhatsAppConnection()
                                        if (resp.isSuccessful && resp.body()?.status == "success") {
                                            val d = resp.body()?.data
                                            val okMsg = "Connected: ${d?.verifiedName ?: "OK"} (${d?.displayPhoneNumber ?: ""})"
                                            statusBanner = true to okMsg
                                            Toast.makeText(context, okMsg, Toast.LENGTH_LONG).show()
                                        } else {
                                            val err = extractErrorMessage(resp.errorBody()?.string(), "Connection test failed")
                                            statusBanner = false to err
                                            Toast.makeText(context, err, Toast.LENGTH_LONG).show()
                                        }
                                    } catch (e: Exception) {
                                        val err = e.localizedMessage ?: "Connection error"
                                        statusBanner = false to err
                                        Toast.makeText(context, err, Toast.LENGTH_SHORT).show()
                                    } finally {
                                        isTestingApi = false
                                    }
                                }
                            },
                            enabled = !isTestingApi && config.isConfigured,
                            shape = RoundedCornerShape(12.dp),
                            modifier = Modifier
                                .weight(1f)
                                .height(46.dp)
                        ) {
                            if (isTestingApi) {
                                CircularProgressIndicator(modifier = Modifier.size(16.dp), strokeWidth = 2.dp)
                            } else {
                                Text("Test API", fontWeight = FontWeight.SemiBold)
                            }
                        }

                        Button(
                            onClick = {
                                scope.launch {
                                    isSavingConfig = true
                                    try {
                                        val resp = RetrofitClient.apiService.saveWhatsAppConfig(
                                            SaveWhatsAppConfigRequest(
                                                phoneNumberId = phoneNumberId.trim(),
                                                wabaId = wabaId.trim(),
                                                accessToken = accessToken.trim(),
                                                defaultCountryCode = countryCode.ifBlank { "91" },
                                                isActive = isApiActive
                                            )
                                        )
                                        if (resp.isSuccessful && resp.body()?.status == "success") {
                                            resp.body()?.data?.let { config = it }
                                            accessToken = ""
                                            statusBanner = true to "Meta WhatsApp API keys saved!"
                                            showSetupDialog = false
                                            Toast.makeText(context, "API Keys Saved!", Toast.LENGTH_SHORT).show()
                                            syncTemplates()
                                        } else {
                                            val err = extractErrorMessage(resp.errorBody()?.string(), "Failed to save settings")
                                            Toast.makeText(context, err, Toast.LENGTH_LONG).show()
                                        }
                                    } catch (e: Exception) {
                                        Toast.makeText(context, e.localizedMessage ?: "Error saving config", Toast.LENGTH_SHORT).show()
                                    } finally {
                                        isSavingConfig = false
                                    }
                                }
                            },
                            enabled = !isSavingConfig,
                            colors = ButtonDefaults.buttonColors(containerColor = WhatsAppGreen),
                            shape = RoundedCornerShape(12.dp),
                            modifier = Modifier
                                .weight(1.3f)
                                .height(46.dp)
                        ) {
                            if (isSavingConfig) {
                                CircularProgressIndicator(color = Color.White, modifier = Modifier.size(16.dp), strokeWidth = 2.dp)
                            } else {
                                Text("Save Keys", color = Color.White, fontWeight = FontWeight.Bold)
                            }
                        }
                    }
                }
            }
        }
    }

    Scaffold(
        containerColor = BackgroundLight,
        topBar = {
            com.ais.restroos.core.components.DarkNavyHeaderBar(
                title = "WhatsApp Marketing",
                subtitle = if (config.isConfigured) "Meta Cloud API Ready" else "Tap key to connect API",
                onBackClick = onBackClick
            ) {
                IconButton(onClick = onNavigateToCampaigns) {
                    Icon(
                        imageVector = Icons.Default.History,
                        contentDescription = "Campaign History",
                        tint = Color.White
                    )
                }
                IconButton(onClick = { showSetupDialog = true }) {
                    Icon(
                        imageVector = Icons.Default.Key,
                        contentDescription = "Meta API Keys",
                        tint = if (config.isConfigured) Color(0xFF4ADE80) else Color(0xFFFBBF24)
                    )
                }
                IconButton(onClick = { loadAll() }) {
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
            WhatsAppLoadingSkeleton(modifier = Modifier.padding(paddingValues))
            return@Scaffold
        }

        LazyColumn(
            modifier = Modifier
                .fillMaxSize()
                .padding(paddingValues),
            contentPadding = PaddingValues(16.dp),
            verticalArrangement = Arrangement.spacedBy(14.dp)
        ) {
            // 1. Premium Hero Overview Card + Campaigns History Button
            item {
                Card(
                    shape = RoundedCornerShape(18.dp),
                    colors = CardDefaults.cardColors(containerColor = Color.Transparent),
                    elevation = CardDefaults.cardElevation(defaultElevation = 2.dp)
                ) {
                    Box(
                        modifier = Modifier
                            .fillMaxWidth()
                            .background(
                                Brush.linearGradient(
                                    colors = listOf(Color(0xFF0F2F24), Color(0xFF165B40))
                                )
                            )
                            .padding(18.dp)
                    ) {
                        Column(verticalArrangement = Arrangement.spacedBy(14.dp)) {
                            Row(
                                modifier = Modifier.fillMaxWidth(),
                                horizontalArrangement = Arrangement.SpaceBetween,
                                verticalAlignment = Alignment.CenterVertically
                            ) {
                                Surface(
                                    shape = RoundedCornerShape(20.dp),
                                    color = Color.White.copy(alpha = 0.14f)
                                ) {
                                    Row(
                                        modifier = Modifier.padding(horizontal = 10.dp, vertical = 5.dp),
                                        verticalAlignment = Alignment.CenterVertically
                                    ) {
                                        Box(
                                            modifier = Modifier
                                                .size(7.dp)
                                                .clip(CircleShape)
                                                .background(if (config.isConfigured) WhatsAppGreen else Color(0xFFFBBF24))
                                        )
                                        Spacer(modifier = Modifier.width(6.dp))
                                        Text(
                                            text = if (config.isConfigured) "Cloud API Connected" else "API Setup Pending",
                                            color = Color.White,
                                            fontSize = 11.sp,
                                            fontWeight = FontWeight.SemiBold
                                        )
                                    }
                                }

                                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                    Surface(
                                        shape = RoundedCornerShape(10.dp),
                                        color = Color.White.copy(alpha = 0.18f),
                                        modifier = Modifier.clickable { onNavigateToCampaigns() }
                                    ) {
                                        Row(
                                            modifier = Modifier.padding(horizontal = 10.dp, vertical = 6.dp),
                                            verticalAlignment = Alignment.CenterVertically
                                        ) {
                                            Icon(
                                                imageVector = Icons.Default.History,
                                                contentDescription = null,
                                                tint = Color.White,
                                                modifier = Modifier.size(14.dp)
                                            )
                                            Spacer(modifier = Modifier.width(5.dp))
                                            Text(
                                                text = "Campaigns ($totalCampaignsCount)",
                                                color = Color.White,
                                                fontSize = 11.5.sp,
                                                fontWeight = FontWeight.Bold
                                            )
                                        }
                                    }

                                    Surface(
                                        shape = RoundedCornerShape(10.dp),
                                        color = Color.White.copy(alpha = 0.16f),
                                        modifier = Modifier.clickable { showSetupDialog = true }
                                    ) {
                                        Row(
                                            modifier = Modifier.padding(horizontal = 10.dp, vertical = 6.dp),
                                            verticalAlignment = Alignment.CenterVertically
                                        ) {
                                            Icon(
                                                imageVector = Icons.Default.Settings,
                                                contentDescription = null,
                                                tint = Color.White,
                                                modifier = Modifier.size(14.dp)
                                            )
                                            Spacer(modifier = Modifier.width(5.dp))
                                            Text(
                                                text = "Keys",
                                                color = Color.White,
                                                fontSize = 11.5.sp,
                                                fontWeight = FontWeight.Bold
                                            )
                                        }
                                    }
                                }
                            }

                            Row(
                                modifier = Modifier.fillMaxWidth(),
                                horizontalArrangement = Arrangement.spacedBy(12.dp)
                            ) {
                                Column(modifier = Modifier.weight(1f)) {
                                    Text(
                                        text = "${config.totalCustomers}",
                                        color = Color.White,
                                        fontWeight = FontWeight.ExtraBold,
                                        fontSize = 24.sp
                                    )
                                    Text(
                                        text = "Total Customers",
                                        color = Color.White.copy(alpha = 0.78f),
                                        fontSize = 11.5.sp
                                    )
                                }
                                Column(modifier = Modifier.weight(1f)) {
                                    Text(
                                        text = "${config.regularCustomers}",
                                        color = Color(0xFF86EFAC),
                                        fontWeight = FontWeight.ExtraBold,
                                        fontSize = 24.sp
                                    )
                                    Text(
                                        text = "Regular VIPs",
                                        color = Color.White.copy(alpha = 0.78f),
                                        fontSize = 11.5.sp
                                    )
                                }
                                Column(modifier = Modifier.weight(1f)) {
                                    Text(
                                        text = "${templates.size}",
                                        color = Color.White,
                                        fontWeight = FontWeight.ExtraBold,
                                        fontSize = 24.sp
                                    )
                                    Text(
                                        text = "Approved Templates",
                                        color = Color.White.copy(alpha = 0.78f),
                                        fontSize = 11.5.sp
                                    )
                                }
                            }
                        }
                    }
                }
            }

            // Status Banner
            if (statusBanner != null) {
                val (isOk, msg) = statusBanner!!
                item {
                    Card(
                        shape = RoundedCornerShape(12.dp),
                        colors = CardDefaults.cardColors(
                            containerColor = if (isOk) StatusGreenLight else StatusRedLight
                        ),
                        border = BorderStroke(
                            1.dp,
                            if (isOk) StatusGreen.copy(alpha = 0.3f) else StatusRed.copy(alpha = 0.3f)
                        )
                    ) {
                        Row(
                            modifier = Modifier
                                .fillMaxWidth()
                                .padding(horizontal = 14.dp, vertical = 10.dp),
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            Text(
                                text = msg,
                                color = if (isOk) StatusGreen else StatusRed,
                                fontSize = 12.5.sp,
                                fontWeight = FontWeight.Medium,
                                modifier = Modifier.weight(1f)
                            )
                            IconButton(
                                onClick = { statusBanner = null },
                                modifier = Modifier.size(28.dp)
                            ) {
                                Icon(
                                    imageVector = Icons.Default.Close,
                                    contentDescription = "Dismiss",
                                    tint = if (isOk) StatusGreen else StatusRed,
                                    modifier = Modifier.size(16.dp)
                                )
                            }
                        }
                    }
                }
            }

            // 2. Approved-Template Campaign Composer Card
            item {
                Card(
                    shape = RoundedCornerShape(18.dp),
                    colors = CardDefaults.cardColors(containerColor = SurfaceWhite),
                    border = BorderStroke(1.dp, LightBorder),
                    elevation = CardDefaults.cardElevation(defaultElevation = 1.dp)
                ) {
                    Column(
                        modifier = Modifier
                            .fillMaxWidth()
                            .padding(16.dp),
                        verticalArrangement = Arrangement.spacedBy(12.dp)
                    ) {
                        Row(
                            modifier = Modifier.fillMaxWidth(),
                            horizontalArrangement = Arrangement.SpaceBetween,
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            Column {
                                Text(
                                    text = "Select Approved Template",
                                    fontWeight = FontWeight.Bold,
                                    fontSize = 15.5.sp,
                                    color = DarkNavy
                                )
                                Text(
                                    text = "Only Meta-approved templates can be sent",
                                    fontSize = 11.5.sp,
                                    color = TextSecondary
                                )
                            }

                            Surface(
                                shape = RoundedCornerShape(10.dp),
                                color = WhatsAppCardBg,
                                border = BorderStroke(1.dp, WhatsAppGreen.copy(alpha = 0.35f)),
                                modifier = Modifier.clickable(enabled = !isLoadingTemplates) {
                                    syncTemplates()
                                }
                            ) {
                                Text(
                                    text = if (isLoadingTemplates) "Loading..." else "Load Templates",
                                    color = WhatsAppGreen,
                                    fontSize = 11.5.sp,
                                    fontWeight = FontWeight.Bold,
                                    modifier = Modifier.padding(horizontal = 10.dp, vertical = 7.dp)
                                )
                            }
                        }

                        if (templates.isNotEmpty()) {
                            Row(
                                modifier = Modifier
                                    .fillMaxWidth()
                                    .horizontalScroll(rememberScrollState()),
                                horizontalArrangement = Arrangement.spacedBy(8.dp)
                            ) {
                                templates.forEach { tpl ->
                                    FilterChip(
                                        selected = templateName == tpl.name,
                                        onClick = { selectTemplate(tpl) },
                                        label = {
                                            Text(
                                                text = "${tpl.name} (${tpl.language} • ${tpl.paramCount} vars)",
                                                fontSize = 11.5.sp
                                            )
                                        }
                                    )
                                }
                            }
                        } else {
                            Surface(
                                shape = RoundedCornerShape(10.dp),
                                color = SecondarySurface,
                                modifier = Modifier.fillMaxWidth()
                            ) {
                                Text(
                                    text = "Tap 'Load Templates' above (or add WABA ID in Keys) to fetch your approved Meta templates.",
                                    fontSize = 12.sp,
                                    color = TextSecondary,
                                    modifier = Modifier.padding(12.dp)
                                )
                            }
                        }

                        OutlinedTextField(
                            value = campaignName,
                            onValueChange = { campaignName = it },
                            label = { Text("Campaign Title *") },
                            placeholder = { Text("e.g. Weekend Dinner Offer") },
                            singleLine = true,
                            shape = RoundedCornerShape(12.dp),
                            modifier = Modifier.fillMaxWidth()
                        )

                        Row(
                            modifier = Modifier.fillMaxWidth(),
                            horizontalArrangement = Arrangement.spacedBy(8.dp),
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            OutlinedTextField(
                                value = templateName,
                                onValueChange = { templateName = it },
                                label = { Text("Template Name *") },
                                singleLine = true,
                                shape = RoundedCornerShape(12.dp),
                                modifier = Modifier.weight(1.4f)
                            )
                            OutlinedTextField(
                                value = languageCode,
                                onValueChange = { languageCode = it },
                                label = { Text("Lang") },
                                singleLine = true,
                                shape = RoundedCornerShape(12.dp),
                                modifier = Modifier.weight(0.6f)
                            )
                        }

                        // Dynamic Template Variable Inputs
                        val activeVars = selectedTemplate?.paramNames ?: emptyList()
                        if (selectedTemplate != null && activeVars.isEmpty()) {
                            Surface(
                                shape = RoundedCornerShape(10.dp),
                                color = StatusGreenLight,
                                border = BorderStroke(1.dp, StatusGreen.copy(alpha = 0.25f)),
                                modifier = Modifier.fillMaxWidth()
                            ) {
                                Row(
                                    modifier = Modifier.padding(horizontal = 12.dp, vertical = 9.dp),
                                    verticalAlignment = Alignment.CenterVertically
                                ) {
                                    Icon(
                                        imageVector = Icons.Default.CheckCircle,
                                        contentDescription = null,
                                        tint = StatusGreen,
                                        modifier = Modifier.size(16.dp)
                                    )
                                    Spacer(modifier = Modifier.width(8.dp))
                                    Text(
                                        text = "Fixed template — no variables needed, ready to send!",
                                        fontSize = 12.sp,
                                        fontWeight = FontWeight.Medium,
                                        color = StatusGreen
                                    )
                                }
                            }
                        } else if (activeVars.isNotEmpty()) {
                            Text(
                                text = "FILL TEMPLATE DATA",
                                fontSize = 10.5.sp,
                                fontWeight = FontWeight.Bold,
                                letterSpacing = 0.6.sp,
                                color = TextSecondary
                            )

                            activeVars.forEach { varName ->
                                val isNameVar = varName.equals("name", ignoreCase = true) ||
                                    varName.equals("customer_name", ignoreCase = true)

                                if (isNameVar) {
                                    Row(
                                        modifier = Modifier
                                            .fillMaxWidth()
                                            .clip(RoundedCornerShape(10.dp))
                                            .background(SecondarySurface)
                                            .padding(horizontal = 12.dp, vertical = 6.dp),
                                        horizontalArrangement = Arrangement.SpaceBetween,
                                        verticalAlignment = Alignment.CenterVertically
                                    ) {
                                        Column(modifier = Modifier.weight(1f)) {
                                            Text(
                                                text = "Auto-fill Customer Name for {{$varName}}",
                                                fontSize = 12.5.sp,
                                                fontWeight = FontWeight.SemiBold,
                                                color = DarkNavy
                                            )
                                            Text(
                                                text = if (autoFillCustomerName) "Uses each customer's saved name" else "Enter custom value below",
                                                fontSize = 11.sp,
                                                color = TextSecondary
                                            )
                                        }
                                        Switch(
                                            checked = autoFillCustomerName,
                                            onCheckedChange = { checked ->
                                                autoFillCustomerName = checked
                                                paramValues = paramValues.toMutableMap().apply {
                                                    put(varName, if (checked) "__AUTO_CUSTOMER_NAME__" else "")
                                                }
                                            },
                                            colors = SwitchDefaults.colors(
                                                checkedThumbColor = Color.White,
                                                checkedTrackColor = WhatsAppGreen
                                            )
                                        )
                                    }
                                }

                                if (!isNameVar || !autoFillCustomerName) {
                                    OutlinedTextField(
                                        value = paramValues[varName]?.takeIf { it != "__AUTO_CUSTOMER_NAME__" } ?: "",
                                        onValueChange = { newVal ->
                                            paramValues = paramValues.toMutableMap().apply {
                                                put(varName, newVal)
                                            }
                                        },
                                        label = { Text("Enter value for {{$varName}} *") },
                                        minLines = 1,
                                        maxLines = 3,
                                        shape = RoundedCornerShape(12.dp),
                                        modifier = Modifier.fillMaxWidth()
                                    )
                                }
                            }
                        }

                        // Audience Selector
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Icon(
                                imageVector = Icons.Default.Group,
                                contentDescription = null,
                                tint = TextSecondary,
                                modifier = Modifier.size(16.dp)
                            )
                            Spacer(modifier = Modifier.width(6.dp))
                            Text(
                                text = "TARGET AUDIENCE",
                                fontSize = 10.5.sp,
                                fontWeight = FontWeight.Bold,
                                letterSpacing = 0.6.sp,
                                color = TextSecondary
                            )
                        }

                        Row(
                            modifier = Modifier
                                .fillMaxWidth()
                                .horizontalScroll(rememberScrollState()),
                            horizontalArrangement = Arrangement.spacedBy(8.dp)
                        ) {
                            FilterChip(
                                selected = audienceType == "ALL",
                                onClick = { audienceType = "ALL" },
                                label = { Text("All (${config.totalCustomers})", fontSize = 12.sp) }
                            )
                            FilterChip(
                                selected = audienceType == "REGULAR",
                                onClick = { audienceType = "REGULAR" },
                                label = { Text("Regular (${config.regularCustomers})", fontSize = 12.sp) }
                            )
                            FilterChip(
                                selected = audienceType == "TEST_SINGLE",
                                onClick = { audienceType = "TEST_SINGLE" },
                                label = { Text("Test 1 Number", fontSize = 12.sp) }
                            )
                        }

                        if (audienceType == "TEST_SINGLE") {
                            OutlinedTextField(
                                value = testPhone,
                                onValueChange = { testPhone = it },
                                label = { Text("Test WhatsApp Number *") },
                                placeholder = { Text("e.g. 9876543210") },
                                singleLine = true,
                                shape = RoundedCornerShape(12.dp),
                                keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Phone),
                                modifier = Modifier.fillMaxWidth()
                            )
                        }

                        // Authentic WhatsApp Chat Bubble Preview
                        Surface(
                            shape = RoundedCornerShape(14.dp),
                            color = Color(0xFFEFEAE2),
                            modifier = Modifier.fillMaxWidth()
                        ) {
                            Column(
                                modifier = Modifier
                                    .fillMaxWidth()
                                    .padding(12.dp),
                                verticalArrangement = Arrangement.spacedBy(6.dp)
                            ) {
                                Text(
                                    text = "WHATSAPP MESSAGE PREVIEW",
                                    fontSize = 10.sp,
                                    fontWeight = FontWeight.Bold,
                                    letterSpacing = 0.6.sp,
                                    color = Color(0xFF5E6D66)
                                )
                                Surface(
                                    shape = RoundedCornerShape(topStart = 4.dp, topEnd = 14.dp, bottomStart = 14.dp, bottomEnd = 14.dp),
                                    color = Color(0xFFE7FFDB),
                                    shadowElevation = 1.dp,
                                    modifier = Modifier.fillMaxWidth(0.92f)
                                ) {
                                    Column(modifier = Modifier.padding(10.dp)) {
                                        Text(
                                            text = buildRenderedPreview(),
                                            fontSize = 13.sp,
                                            lineHeight = 18.sp,
                                            color = DarkNavy
                                        )
                                        Spacer(modifier = Modifier.height(4.dp))
                                        Row(
                                            modifier = Modifier.fillMaxWidth(),
                                            horizontalArrangement = Arrangement.End,
                                            verticalAlignment = Alignment.CenterVertically
                                        ) {
                                            Text(
                                                text = "Now",
                                                fontSize = 10.sp,
                                                color = Color(0xFF667781)
                                            )
                                            Spacer(modifier = Modifier.width(3.dp))
                                            Icon(
                                                imageVector = Icons.Default.DoneAll,
                                                contentDescription = null,
                                                tint = Color(0xFF53BDEB),
                                                modifier = Modifier.size(14.dp)
                                            )
                                        }
                                    }
                                }
                            }
                        }

                        Button(
                            onClick = {
                                scope.launch {
                                    isSending = true
                                    statusBanner = null
                                    try {
                                        val renderedPreview = buildRenderedPreview()
                                        val resp = RetrofitClient.apiService.sendWhatsAppOffer(
                                            SendWhatsAppOfferRequest(
                                                campaignName = campaignName.trim(),
                                                templateName = templateName.trim(),
                                                languageCode = languageCode.trim().ifBlank { "en" },
                                                offerMessage = renderedPreview,
                                                templateParams = paramValues,
                                                audienceType = audienceType,
                                                testPhone = testPhone.trim(),
                                                paramCount = selectedTemplate?.paramCount ?: paramValues.size
                                            )
                                        )
                                        if (resp.isSuccessful && resp.body()?.status == "success") {
                                            val data = resp.body()?.data
                                            val cmp = data?.campaign
                                            val errNote = data?.lastError
                                            statusBanner = if (cmp != null && cmp.sentCount > 0) {
                                                totalCampaignsCount += 1
                                                true to "Sent ${cmp.sentCount}/${cmp.totalRecipients} messages! ${if ((data.queuedLeft) > 0) "(${data.queuedLeft} queued)" else ""}"
                                            } else {
                                                false to (errNote ?: resp.body()?.message ?: "Messages could not be delivered.")
                                            }
                                        } else {
                                            val err = extractErrorMessage(resp.errorBody()?.string(), "Failed to send campaign")
                                            statusBanner = false to err
                                        }
                                    } catch (e: Exception) {
                                        statusBanner = false to (e.localizedMessage ?: "Network error")
                                    } finally {
                                        isSending = false
                                    }
                                }
                            },
                            enabled = !isSending && campaignName.isNotBlank() && templateName.isNotBlank(),
                            colors = ButtonDefaults.buttonColors(containerColor = WhatsAppGreen),
                            shape = RoundedCornerShape(14.dp),
                            modifier = Modifier
                                .fillMaxWidth()
                                .height(50.dp)
                        ) {
                            if (isSending) {
                                CircularProgressIndicator(color = Color.White, modifier = Modifier.size(18.dp), strokeWidth = 2.dp)
                                Spacer(modifier = Modifier.width(8.dp))
                                Text("Sending via Meta API...", color = Color.White, fontWeight = FontWeight.Bold)
                            } else {
                                Icon(Icons.AutoMirrored.Filled.Send, contentDescription = null, tint = Color.White, modifier = Modifier.size(18.dp))
                                Spacer(modifier = Modifier.width(8.dp))
                                Text("Send Template Campaign", color = Color.White, fontWeight = FontWeight.Bold, fontSize = 14.5.sp)
                            }
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun WhatsAppLoadingSkeleton(modifier: Modifier = Modifier) {
    val transition = rememberInfiniteTransition(label = "waSkeleton")
    val alpha by transition.animateFloat(
        initialValue = 0.35f,
        targetValue = 0.75f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 750),
            repeatMode = RepeatMode.Reverse
        ),
        label = "waSkeletonAlpha"
    )
    val shimmerColor = Color(0xFFE2E8F0).copy(alpha = alpha)

    Column(
        modifier = modifier
            .fillMaxSize()
            .padding(16.dp),
        verticalArrangement = Arrangement.spacedBy(14.dp)
    ) {
        Box(
            modifier = Modifier
                .fillMaxWidth()
                .height(132.dp)
                .clip(RoundedCornerShape(18.dp))
                .background(shimmerColor)
        )
        Box(
            modifier = Modifier
                .fillMaxWidth()
                .height(56.dp)
                .clip(RoundedCornerShape(14.dp))
                .background(shimmerColor)
        )
        Box(
            modifier = Modifier
                .fillMaxWidth()
                .height(220.dp)
                .clip(RoundedCornerShape(18.dp))
                .background(shimmerColor)
        )
        Box(
            modifier = Modifier
                .fillMaxWidth()
                .height(50.dp)
                .clip(RoundedCornerShape(14.dp))
                .background(shimmerColor)
        )
    }
}
