package com.ais.restroos.feature.settings

import android.net.Uri
import android.widget.Toast
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.filled.Add
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.Delete
import androidx.compose.material.icons.filled.Edit
import androidx.compose.material.icons.filled.QrCode2
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material.icons.filled.Upload
import androidx.compose.material.icons.filled.Visibility
import androidx.compose.material.icons.filled.VisibilityOff
import androidx.compose.material.icons.filled.Wifi
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import coil.compose.AsyncImage
import com.ais.restroos.core.theme.*
import com.ais.restroos.data.remote.RetrofitClient
import com.ais.restroos.data.remote.dtos.WifiCredentialDto
import kotlinx.coroutines.launch
import okhttp3.MediaType.Companion.toMediaTypeOrNull
import okhttp3.MultipartBody
import okhttp3.RequestBody.Companion.toRequestBody
import org.json.JSONObject

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun WifiManagementScreen(
    onBackClick: () -> Unit
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()

    var isLoading by remember { mutableStateOf(true) }
    var wifiList by remember { mutableStateOf<List<WifiCredentialDto>>(emptyList()) }
    var maxLimit by remember { mutableStateOf(1) }
    var errorMessage by remember { mutableStateOf<String?>(null) }

    // Add / Edit Dialog State
    var showFormDialog by remember { mutableStateOf(false) }
    var editingItem by remember { mutableStateOf<WifiCredentialDto?>(null) }
    var ssidInput by remember { mutableStateOf("") }
    var passwordInput by remember { mutableStateOf("") }
    var showFormPassword by remember { mutableStateOf(false) }
    var selectedQrUri by remember { mutableStateOf<Uri?>(null) }
    var removeExistingQr by remember { mutableStateOf(false) }
    var isSaving by remember { mutableStateOf(false) }
    var formError by remember { mutableStateOf<String?>(null) }
    var wifiToDelete by remember { mutableStateOf<WifiCredentialDto?>(null) }
    var isDeletingWifi by remember { mutableStateOf(false) }

    val qrPickerLauncher = rememberLauncherForActivityResult(
        contract = ActivityResultContracts.GetContent()
    ) { uri: Uri? ->
        if (uri != null) {
            selectedQrUri = uri
            removeExistingQr = false
        }
    }

    fun extractErrorMessage(errBody: String?, fallback: String): String {
        if (errBody.isNullOrBlank()) return fallback
        return try {
            JSONObject(errBody).optString("message", fallback).ifBlank { fallback }
        } catch (_: Exception) {
            fallback
        }
    }

    fun loadWifiList() {
        scope.launch {
            isLoading = true
            errorMessage = null
            try {
                val resp = RetrofitClient.apiService.getWifiCredentials()
                if (resp.isSuccessful && resp.body()?.status == "success") {
                    val data = resp.body()?.data
                    wifiList = data?.items ?: emptyList()
                    maxLimit = data?.maxLimit ?: 1
                } else {
                    errorMessage = extractErrorMessage(resp.errorBody()?.string(), "Failed to load Wi-Fi list")
                }
            } catch (e: Exception) {
                errorMessage = e.localizedMessage ?: "Network error"
            } finally {
                isLoading = false
            }
        }
    }

    if (wifiToDelete != null) {
        val target = wifiToDelete!!
        AlertDialog(
            onDismissRequest = { if (!isDeletingWifi) wifiToDelete = null },
            containerColor = SurfaceWhite,
            shape = RoundedCornerShape(16.dp),
            title = { Text("Delete Wi-Fi Credential?", fontWeight = FontWeight.Bold, color = DarkNavy) },
            text = {
                Text("Delete ${target.ssid.ifBlank { "QR Wi-Fi" }}? If a QR code is attached, it will also be deleted from server.")
            },
            confirmButton = {
                Button(
                    onClick = {
                        if (isDeletingWifi) return@Button
                        isDeletingWifi = true
                        scope.launch {
                            try {
                                val resp = RetrofitClient.apiService.deleteWifiCredential(target.id)
                                if (resp.isSuccessful) {
                                    Toast.makeText(context, "Wi-Fi deleted!", Toast.LENGTH_SHORT).show()
                                    wifiToDelete = null
                                    loadWifiList()
                                } else {
                                    Toast.makeText(context, "Failed to delete Wi-Fi", Toast.LENGTH_SHORT).show()
                                }
                            } catch (e: Exception) {
                                Toast.makeText(context, e.localizedMessage ?: "Network error", Toast.LENGTH_SHORT).show()
                            } finally {
                                isDeletingWifi = false
                            }
                        }
                    },
                    enabled = !isDeletingWifi,
                    colors = ButtonDefaults.buttonColors(containerColor = StatusRed)
                ) {
                    Text("Delete", color = Color.White, fontWeight = FontWeight.Bold)
                }
            },
            dismissButton = {
                TextButton(onClick = { if (!isDeletingWifi) wifiToDelete = null }) {
                    Text("Cancel")
                }
            }
        )
    }

    fun openAddDialog() {
        if (wifiList.size >= maxLimit) {
            Toast.makeText(
                context,
                "Plan limit reached ($maxLimit Wi-Fi max). Upgrade plan to add more.",
                Toast.LENGTH_LONG
            ).show()
            return
        }
        editingItem = null
        ssidInput = ""
        passwordInput = ""
        selectedQrUri = null
        removeExistingQr = false
        formError = null
        showFormDialog = true
    }

    fun openEditDialog(item: WifiCredentialDto) {
        editingItem = item
        ssidInput = item.ssid
        passwordInput = item.password
        selectedQrUri = null
        removeExistingQr = false
        formError = null
        showFormDialog = true
    }

    LaunchedEffect(Unit) {
        loadWifiList()
    }

    if (showFormDialog) {
        Dialog(
            onDismissRequest = { if (!isSaving) showFormDialog = false },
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
                        Text(
                            text = if (editingItem == null) "Add Wi-Fi & QR Code" else "Update Wi-Fi & QR Code",
                            fontWeight = FontWeight.Bold,
                            fontSize = 16.5.sp,
                            color = DarkNavy
                        )
                        IconButton(
                            onClick = { if (!isSaving) showFormDialog = false },
                            modifier = Modifier.size(30.dp)
                        ) {
                            Icon(Icons.Default.Close, contentDescription = "Close", tint = TextSecondary)
                        }
                    }

                    HorizontalDivider(color = LightBorder)

                    // Optional Wi-Fi QR Code Upload
                    Text(
                        text = "Wi-Fi QR Code (Optional)",
                        fontSize = 12.sp,
                        fontWeight = FontWeight.SemiBold,
                        color = DarkNavy
                    )

                    val existingQrUrl = if (!removeExistingQr) editingItem?.qrImageUrl.orEmpty() else ""
                    val hasQrPreview = selectedQrUri != null || existingQrUrl.isNotBlank()

                    Surface(
                        shape = RoundedCornerShape(14.dp),
                        color = SecondarySurface,
                        border = BorderStroke(1.dp, LightBorder),
                        modifier = Modifier
                            .fillMaxWidth()
                            .clickable(enabled = !isSaving) { qrPickerLauncher.launch("image/*") }
                    ) {
                        Column(
                            modifier = Modifier
                                .fillMaxWidth()
                                .padding(14.dp),
                            horizontalAlignment = Alignment.CenterHorizontally,
                            verticalArrangement = Arrangement.spacedBy(8.dp)
                        ) {
                            if (hasQrPreview) {
                                AsyncImage(
                                    model = selectedQrUri ?: existingQrUrl,
                                    contentDescription = "Wi-Fi QR Preview",
                                    modifier = Modifier
                                        .size(140.dp)
                                        .clip(RoundedCornerShape(12.dp))
                                        .background(Color.White),
                                    contentScale = ContentScale.Crop
                                )
                                Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                                    TextButton(onClick = { qrPickerLauncher.launch("image/*") }) {
                                        Text("Change QR", color = RoyalBlue, fontWeight = FontWeight.Bold)
                                    }
                                    TextButton(onClick = {
                                        selectedQrUri = null
                                        removeExistingQr = true
                                    }) {
                                        Text("Remove QR", color = StatusRed, fontWeight = FontWeight.Bold)
                                    }
                                }
                            } else {
                                Icon(
                                    imageVector = Icons.Default.Upload,
                                    contentDescription = null,
                                    tint = RoyalBlue,
                                    modifier = Modifier.size(28.dp)
                                )
                                Text(
                                    text = "Tap to Upload Wi-Fi QR Image",
                                    fontSize = 13.sp,
                                    fontWeight = FontWeight.SemiBold,
                                    color = DarkNavy
                                )
                                Text(
                                    text = "Replacing QR automatically deletes the old QR",
                                    fontSize = 11.sp,
                                    color = TextSecondary
                                )
                            }
                        }
                    }

                    OutlinedTextField(
                        value = ssidInput,
                        onValueChange = {
                            ssidInput = it
                            formError = null
                        },
                        label = { Text("Wi-Fi Name (SSID)") },
                        placeholder = { Text("e.g. RestroGuest_5G") },
                        singleLine = true,
                        shape = RoundedCornerShape(12.dp),
                        modifier = Modifier.fillMaxWidth()
                    )

                    OutlinedTextField(
                        value = passwordInput,
                        onValueChange = {
                            passwordInput = it
                            formError = null
                        },
                        label = {
                            Text(if (ssidInput.isNotBlank()) "Wi-Fi Password *" else "Wi-Fi Password")
                        },
                        placeholder = { Text("Required if SSID is entered") },
                        singleLine = true,
                        shape = RoundedCornerShape(12.dp),
                        visualTransformation = if (showFormPassword) VisualTransformation.None else PasswordVisualTransformation(),
                        trailingIcon = {
                            IconButton(onClick = { showFormPassword = !showFormPassword }) {
                                Icon(
                                    imageVector = if (showFormPassword) Icons.Default.VisibilityOff else Icons.Default.Visibility,
                                    contentDescription = "Toggle password"
                                )
                            }
                        },
                        modifier = Modifier.fillMaxWidth()
                    )

                    if (formError != null) {
                        Text(
                            text = formError!!,
                            color = StatusRed,
                            fontSize = 12.sp,
                            fontWeight = FontWeight.Medium
                        )
                    }

                    Button(
                        onClick = {
                            val cleanSsid = ssidInput.trim()
                            val cleanPass = passwordInput.trim()
                            val hasQrNow = selectedQrUri != null || (!removeExistingQr && !editingItem?.qrImageUrl.isNullOrBlank())

                            if (cleanSsid.isNotBlank() && cleanPass.isBlank()) {
                                formError = "Password is compulsory when Wi-Fi SSID is entered."
                                return@Button
                            }
                            if (cleanSsid.isBlank() && !hasQrNow) {
                                formError = "Please upload a Wi-Fi QR code or enter Wi-Fi SSID & password."
                                return@Button
                            }

                            scope.launch {
                                isSaving = true
                                formError = null
                                try {
                                    val textType = "text/plain".toMediaTypeOrNull()
                                    val idPart = (editingItem?.id ?: "").toRequestBody(textType)
                                    val ssidPart = cleanSsid.toRequestBody(textType)
                                    val passPart = cleanPass.toRequestBody(textType)
                                    val removePart = (if (removeExistingQr) "1" else "0").toRequestBody(textType)

                                    var qrPart: MultipartBody.Part? = null
                                    selectedQrUri?.let { uri ->
                                        val bytes = context.contentResolver.openInputStream(uri)?.use { it.readBytes() }
                                        if (bytes != null) {
                                            val mime = context.contentResolver.getType(uri) ?: "image/jpeg"
                                            val reqFile = bytes.toRequestBody(mime.toMediaTypeOrNull())
                                            qrPart = MultipartBody.Part.createFormData("qr_image", "wifi_qr.jpg", reqFile)
                                        }
                                    }

                                    val resp = RetrofitClient.apiService.saveWifiCredential(
                                        id = idPart,
                                        ssid = ssidPart,
                                        password = passPart,
                                        removeQr = removePart,
                                        qrImage = qrPart
                                    )

                                    if (resp.isSuccessful && resp.body()?.status == "success") {
                                        showFormDialog = false
                                        Toast.makeText(context, "Wi-Fi saved!", Toast.LENGTH_SHORT).show()
                                        loadWifiList()
                                    } else {
                                        formError = extractErrorMessage(resp.errorBody()?.string(), "Failed to save Wi-Fi")
                                    }
                                } catch (e: Exception) {
                                    formError = e.localizedMessage ?: "Network error"
                                } finally {
                                    isSaving = false
                                }
                            }
                        },
                        enabled = !isSaving,
                        colors = ButtonDefaults.buttonColors(containerColor = RoyalBlue),
                        shape = RoundedCornerShape(12.dp),
                        modifier = Modifier
                            .fillMaxWidth()
                            .height(48.dp)
                    ) {
                        if (isSaving) {
                            CircularProgressIndicator(color = Color.White, modifier = Modifier.size(18.dp), strokeWidth = 2.dp)
                        } else {
                            Text(
                                text = if (editingItem == null) "Save Wi-Fi" else "Update Wi-Fi",
                                color = Color.White,
                                fontWeight = FontWeight.Bold
                            )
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
                title = "Wi-Fi QR & Credentials",
                subtitle = "${wifiList.size} / $maxLimit Wi-Fi Slots Used",
                onBackClick = onBackClick
            ) {
                IconButton(onClick = { loadWifiList() }) {
                    Icon(Icons.Default.Refresh, contentDescription = "Refresh", tint = Color.White)
                }
            }
        },
        floatingActionButton = {
            ExtendedFloatingActionButton(
                onClick = { openAddDialog() },
                containerColor = if (wifiList.size < maxLimit) RoyalBlue else Color(0xFF94A3B8),
                contentColor = Color.White
            ) {
                Icon(Icons.Default.Add, contentDescription = null)
                Spacer(modifier = Modifier.width(6.dp))
                Text("Add Wi-Fi", fontWeight = FontWeight.Bold)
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
                CircularProgressIndicator(color = RoyalBlue)
            }
            return@Scaffold
        }

        LazyColumn(
            modifier = Modifier
                .fillMaxSize()
                .padding(paddingValues),
            contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 16.dp, bottom = 90.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp)
        ) {
            // Plan Limit Banner
            item {
                Card(
                    shape = RoundedCornerShape(14.dp),
                    colors = CardDefaults.cardColors(containerColor = SaffronLight),
                    border = BorderStroke(1.dp, RoyalBlue.copy(alpha = 0.25f))
                ) {
                    Row(
                        modifier = Modifier
                            .fillMaxWidth()
                            .padding(14.dp),
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        Icon(Icons.Default.Wifi, contentDescription = null, tint = RoyalBlue)
                        Spacer(modifier = Modifier.width(10.dp))
                        Column(modifier = Modifier.weight(1f)) {
                            Text(
                                text = "Plan Allowance: ${wifiList.size} of $maxLimit Wi-Fi Used",
                                fontWeight = FontWeight.Bold,
                                fontSize = 13.sp,
                                color = DarkNavy
                            )
                            Text(
                                text = "Upload Wi-Fi QR code (optional) or add SSID + Password.",
                                fontSize = 11.5.sp,
                                color = TextSecondary
                            )
                        }
                    }
                }
            }

            if (errorMessage != null) {
                item {
                    Card(
                        shape = RoundedCornerShape(12.dp),
                        colors = CardDefaults.cardColors(containerColor = StatusRedLight)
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

            if (wifiList.isEmpty() && errorMessage == null) {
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
                                imageVector = Icons.Default.QrCode2,
                                contentDescription = null,
                                tint = RoyalBlue,
                                modifier = Modifier.size(40.dp)
                            )
                            Text(
                                text = "No Wi-Fi Credentials Added",
                                fontWeight = FontWeight.Bold,
                                fontSize = 15.sp,
                                color = DarkNavy
                            )
                            Text(
                                text = "Tap '+ Add Wi-Fi' to upload your Wi-Fi QR code or save SSID & Password.",
                                fontSize = 12.5.sp,
                                color = TextSecondary
                            )
                        }
                    }
                }
            } else {
                items(wifiList, key = { it.id }) { item ->
                    var showPass by remember { mutableStateOf(false) }
                    Card(
                        shape = RoundedCornerShape(16.dp),
                        colors = CardDefaults.cardColors(containerColor = SurfaceWhite),
                        border = BorderStroke(1.dp, LightBorder)
                    ) {
                        Row(
                            modifier = Modifier
                                .fillMaxWidth()
                                .padding(14.dp),
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            if (item.qrImageUrl.isNotBlank()) {
                                AsyncImage(
                                    model = item.qrImageUrl,
                                    contentDescription = "Wi-Fi QR",
                                    modifier = Modifier
                                        .size(68.dp)
                                        .clip(RoundedCornerShape(10.dp))
                                        .background(SecondarySurface),
                                    contentScale = ContentScale.Crop
                                )
                            } else {
                                Box(
                                    modifier = Modifier
                                        .size(68.dp)
                                        .clip(RoundedCornerShape(10.dp))
                                        .background(SaffronLight),
                                    contentAlignment = Alignment.Center
                                ) {
                                    Icon(
                                        imageVector = Icons.Default.Wifi,
                                        contentDescription = null,
                                        tint = RoyalBlue,
                                        modifier = Modifier.size(30.dp)
                                    )
                                }
                            }

                            Spacer(modifier = Modifier.width(12.dp))

                            Column(modifier = Modifier.weight(1f)) {
                                Text(
                                    text = item.ssid.ifBlank { "QR Only Wi-Fi" },
                                    fontWeight = FontWeight.Bold,
                                    fontSize = 14.5.sp,
                                    color = DarkNavy
                                )
                                if (item.password.isNotBlank()) {
                                    Row(verticalAlignment = Alignment.CenterVertically) {
                                        Text(
                                            text = if (showPass) item.password else "••••••••",
                                            fontSize = 12.5.sp,
                                            color = TextSecondary
                                        )
                                        IconButton(
                                            onClick = { showPass = !showPass },
                                            modifier = Modifier.size(26.dp)
                                        ) {
                                            Icon(
                                                imageVector = if (showPass) Icons.Default.VisibilityOff else Icons.Default.Visibility,
                                                contentDescription = "Show/Hide",
                                                tint = TextSecondary,
                                                modifier = Modifier.size(15.dp)
                                            )
                                        }
                                    }
                                }
                                if (item.qrImageUrl.isNotBlank()) {
                                    Text(
                                        text = "QR Code Uploaded",
                                        fontSize = 11.sp,
                                        color = StatusGreen,
                                        fontWeight = FontWeight.SemiBold
                                    )
                                }
                            }

                            IconButton(onClick = { openEditDialog(item) }) {
                                Icon(Icons.Default.Edit, contentDescription = "Edit", tint = RoyalBlue)
                            }
                            IconButton(onClick = { wifiToDelete = item }) {
                                Icon(Icons.Default.Delete, contentDescription = "Delete", tint = StatusRed)
                            }
                        }
                    }
                }
            }
        }
    }
}
