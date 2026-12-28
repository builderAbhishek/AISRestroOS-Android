package com.ais.restroos.data.printer

import android.annotation.SuppressLint
import android.bluetooth.BluetoothAdapter
import android.bluetooth.BluetoothDevice
import android.bluetooth.BluetoothManager
import android.bluetooth.BluetoothSocket
import android.content.Context
import com.ais.restroos.domain.model.PrinterState
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.firstOrNull
import kotlinx.coroutines.sync.Mutex
import kotlinx.coroutines.sync.withLock
import kotlinx.coroutines.withContext
import java.io.OutputStream
import java.util.UUID

data class PrinterDeviceInfo(
    val name: String,
    val macAddress: String,
    val isPaired: Boolean = true,
    val isConnected: Boolean = false
)

object BluetoothPrinterService {

    // Standard Bluetooth Classic SPP UUID
    private val SPP_UUID: UUID = UUID.fromString("00001101-0000-1000-8000-00805F9B34FB")

    @Volatile
    private var appContext: Context? = null

    fun initialize(context: Context) {
        appContext = context.applicationContext
    }

    private val bluetoothAdapter: BluetoothAdapter?
        get() = (appContext?.getSystemService(Context.BLUETOOTH_SERVICE) as? BluetoothManager)?.adapter

    private var activeSocket: BluetoothSocket? = null
    private var outputStream: OutputStream? = null

    @Volatile
    private var lastConnectedMac: String? = null
    @Volatile
    private var lastConnectedName: String? = null

    private val _printerState = MutableStateFlow(PrinterState.OFFLINE)
    val printerState: StateFlow<PrinterState> = _printerState.asStateFlow()

    private val _connectedDeviceName = MutableStateFlow<String?>(null)
    val connectedDeviceName: StateFlow<String?> = _connectedDeviceName.asStateFlow()

    private val _connectedDeviceAddress = MutableStateFlow<String?>(null)
    val connectedDeviceAddress: StateFlow<String?> = _connectedDeviceAddress.asStateFlow()

    private val printMutex = Mutex()
    private val connectMutex = Mutex()

    fun isBluetoothAvailable(): Boolean {
        return bluetoothAdapter != null && bluetoothAdapter?.isEnabled == true
    }

    suspend fun isPrinterConfigured(): Boolean {
        if (!lastConnectedMac.isNullOrBlank() || !_connectedDeviceAddress.value.isNullOrBlank()) {
            return true
        }
        val ctx = appContext ?: return false
        val savedMac = com.ais.restroos.data.local.PreferencesManager(ctx).printerMac.firstOrNull()
        return !savedMac.isNullOrBlank()
    }

    @SuppressLint("MissingPermission")
    fun getPairedDevices(): List<PrinterDeviceInfo> {
        val adapter = bluetoothAdapter ?: return emptyList()
        if (!adapter.isEnabled) return emptyList()

        return try {
            val activeAddr = _connectedDeviceAddress.value
            val isOnline = _printerState.value == PrinterState.ONLINE && activeSocket?.isConnected == true
            adapter.bondedDevices.map { device ->
                PrinterDeviceInfo(
                    name = device.name ?: "Unknown Printer",
                    macAddress = device.address,
                    isPaired = true,
                    isConnected = isOnline && !activeAddr.isNullOrBlank() && device.address.equals(activeAddr, ignoreCase = true)
                )
            }
        } catch (e: Exception) {
            emptyList()
        }
    }

    suspend fun connectToPrinter(macAddress: String, name: String): Result<Unit> {
        return connectMutex.withLock {
            connectInternal(macAddress, name)
        }
    }

    @SuppressLint("MissingPermission")
    private suspend fun connectInternal(macAddress: String, name: String): Result<Unit> {
        return withContext(Dispatchers.IO) {
            try {
                _printerState.value = PrinterState.CONNECTING
                closeSocketQuietly()

                val adapter = bluetoothAdapter ?: run {
                    _printerState.value = PrinterState.OFFLINE
                    return@withContext Result.failure(Exception("Bluetooth not supported on device"))
                }
                if (!adapter.isEnabled) {
                    _printerState.value = PrinterState.OFFLINE
                    return@withContext Result.failure(Exception("Bluetooth is turned off"))
                }

                val device: BluetoothDevice = adapter.getRemoteDevice(macAddress)
                adapter.cancelDiscovery()

                var socket: BluetoothSocket? = null
                try {
                    socket = device.createRfcommSocketToServiceRecord(SPP_UUID)
                    socket.connect()
                } catch (secureEx: Exception) {
                    try {
                        socket?.close()
                    } catch (_: Exception) {}
                    // Fallback to insecure RFCOMM for thermal printers that reject secure pairing handshake
                    socket = device.createInsecureRfcommSocketToServiceRecord(SPP_UUID)
                    socket.connect()
                }

                activeSocket = socket
                outputStream = socket.outputStream
                lastConnectedMac = macAddress
                lastConnectedName = name

                _printerState.value = PrinterState.ONLINE
                _connectedDeviceName.value = name
                _connectedDeviceAddress.value = macAddress

                Result.success(Unit)
            } catch (e: Exception) {
                closeSocketQuietly()
                _connectedDeviceName.value = null
                _connectedDeviceAddress.value = null
                _printerState.value = PrinterState.OFFLINE
                Result.failure(Exception("Failed to connect to printer ($macAddress): ${e.message}"))
            }
        }
    }

    suspend fun autoConnectSavedPrinter(context: Context) {
        initialize(context)
        connectMutex.withLock {
            withContext(Dispatchers.IO) {
                try {
                    if (_printerState.value == PrinterState.ONLINE && activeSocket?.isConnected == true) {
                        return@withContext
                    }

                    val prefs = com.ais.restroos.data.local.PreferencesManager(context)
                    var savedMac = prefs.printerMac.firstOrNull()
                    var savedName = prefs.printerName.firstOrNull() ?: "Thermal Printer"

                    if (savedMac.isNullOrBlank()) {
                        try {
                            val token = prefs.getAuthToken()
                            if (!token.isNullOrBlank()) {
                                val resp = com.ais.restroos.data.remote.RetrofitClient.apiService.getDevices()
                                if (resp.isSuccessful) {
                                    val onlinePrinter = resp.body()?.data?.firstOrNull {
                                        it.device_type.equals("PRINTER", ignoreCase = true) && !it.mac_address.isNullOrBlank()
                                    }
                                    if (onlinePrinter?.mac_address != null) {
                                        savedMac = onlinePrinter.mac_address
                                        savedName = onlinePrinter.device_name
                                        prefs.savePrinterConfig(
                                            macAddress = onlinePrinter.mac_address,
                                            name = onlinePrinter.device_name,
                                            paperWidth = onlinePrinter.paper_width
                                        )
                                    }
                                }
                            }
                        } catch (_: Exception) {}
                    }

                    if (savedMac.isNullOrBlank()) {
                        _printerState.value = PrinterState.OFFLINE
                        return@withContext
                    }

                    lastConnectedMac = savedMac
                    lastConnectedName = savedName

                    if (!isBluetoothAvailable()) {
                        _printerState.value = PrinterState.OFFLINE
                        return@withContext
                    }

                    connectInternal(savedMac, savedName)
                } catch (_: Exception) {
                    _printerState.value = PrinterState.OFFLINE
                }
            }
        }
    }

    private suspend fun resolveTargetPrinter(): Pair<String, String>? {
        val memMac = _connectedDeviceAddress.value ?: lastConnectedMac
        val memName = _connectedDeviceName.value ?: lastConnectedName ?: "Thermal Printer"
        if (!memMac.isNullOrBlank()) {
            return memMac to memName
        }
        val ctx = appContext ?: return null
        val prefs = com.ais.restroos.data.local.PreferencesManager(ctx)
        val savedMac = prefs.printerMac.firstOrNull()
        val savedName = prefs.printerName.firstOrNull() ?: "Thermal Printer"
        return if (!savedMac.isNullOrBlank()) savedMac to savedName else null
    }

    private fun writeChunked(stream: OutputStream, bytes: ByteArray) {
        val chunkSize = 512
        var offset = 0
        while (offset < bytes.size) {
            val count = minOf(chunkSize, bytes.size - offset)
            stream.write(bytes, offset, count)
            stream.flush()
            offset += count
            if (offset < bytes.size) {
                Thread.sleep(20)
            }
        }
    }

    suspend fun printData(bytes: ByteArray): Result<Unit> {
        return printMutex.withLock {
            withContext(Dispatchers.IO) {
                if (!isBluetoothAvailable()) {
                    _printerState.value = PrinterState.OFFLINE
                    return@withContext Result.failure(Exception("Bluetooth is turned off"))
                }

                // 1. Ensure active socket (auto-connect if printer slept or disconnected)
                if (outputStream == null || activeSocket?.isConnected != true) {
                    val target = resolveTargetPrinter()
                        ?: return@withContext Result.failure(Exception("No printer selected. Configure printer in Settings."))
                    val connRes = connectToPrinter(target.first, target.second)
                    if (connRes.isFailure) {
                        return@withContext Result.failure(
                            Exception(connRes.exceptionOrNull()?.message ?: "Printer is offline")
                        )
                    }
                }

                // 2. Write bytes; if socket was stale (broken pipe), reconnect once and retry
                try {
                    val stream = outputStream ?: throw Exception("Printer stream unavailable")
                    writeChunked(stream, bytes)
                    Result.success(Unit)
                } catch (firstErr: Exception) {
                    closeSocketQuietly()
                    val target = resolveTargetPrinter()
                    if (target != null) {
                        val reconnectRes = connectToPrinter(target.first, target.second)
                        if (reconnectRes.isSuccess) {
                            return@withContext try {
                                val retryStream = outputStream ?: throw Exception("Printer stream unavailable")
                                writeChunked(retryStream, bytes)
                                Result.success(Unit)
                            } catch (retryErr: Exception) {
                                closeSocketQuietly()
                                _printerState.value = PrinterState.ERROR
                                Result.failure(Exception("Print failed after retry: ${retryErr.message}"))
                            }
                        }
                    }
                    _printerState.value = PrinterState.ERROR
                    Result.failure(Exception("Print write error: ${firstErr.message}"))
                }
            }
        }
    }

    private fun closeSocketQuietly() {
        try {
            outputStream?.close()
            activeSocket?.close()
        } catch (_: Exception) { }
        outputStream = null
        activeSocket = null
    }

    fun disconnect() {
        closeSocketQuietly()
        _connectedDeviceName.value = null
        _connectedDeviceAddress.value = null
        _printerState.value = PrinterState.OFFLINE
    }
}
