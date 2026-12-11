package com.ais.restroos.core.network

import android.content.Context
import android.net.ConnectivityManager
import android.net.Network
import android.net.NetworkCapabilities
import android.net.NetworkRequest
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.Job
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch

object NetworkMonitor {

    private val _isOnline = MutableStateFlow(true)
    val isOnline: StateFlow<Boolean> = _isOnline.asStateFlow()

    @Volatile
    private var initialized = false
    private var appContext: Context? = null
    private val scope = CoroutineScope(SupervisorJob() + Dispatchers.Default)
    private var offlineDebounceJob: Job? = null

    private fun postConnectivityUpdate(online: Boolean) {
        if (online) {
            offlineDebounceJob?.cancel()
            offlineDebounceJob = null
            _isOnline.value = true
        } else {
            if (!_isOnline.value || offlineDebounceJob?.isActive == true) return
            offlineDebounceJob = scope.launch {
                // Wait 2.5s before showing offline dialog so lock/unlock & Wi-Fi handoffs don't flicker
                delay(2500L)
                val ctx = appContext
                val stillOffline = ctx == null || !checkConnectivityNow(ctx)
                if (stillOffline) {
                    _isOnline.value = false
                }
            }
        }
    }

    fun initialize(context: Context) {
        if (initialized) return
        initialized = true
        appContext = context.applicationContext
        _isOnline.value = checkConnectivityNow(context.applicationContext)

        try {
            val cm = context.applicationContext.getSystemService(Context.CONNECTIVITY_SERVICE) as? ConnectivityManager
                ?: return
            val request = NetworkRequest.Builder()
                .addCapability(NetworkCapabilities.NET_CAPABILITY_INTERNET)
                .build()

            cm.registerNetworkCallback(request, object : ConnectivityManager.NetworkCallback() {
                override fun onAvailable(network: Network) {
                    postConnectivityUpdate(checkConnectivityNow(context.applicationContext))
                }

                override fun onLost(network: Network) {
                    postConnectivityUpdate(checkConnectivityNow(context.applicationContext))
                }

                override fun onCapabilitiesChanged(network: Network, networkCapabilities: NetworkCapabilities) {
                    postConnectivityUpdate(checkConnectivityNow(context.applicationContext))
                }
            })
        } catch (_: Exception) {
            _isOnline.value = checkConnectivityNow(context.applicationContext)
        }
    }

    fun refreshStatus(): Boolean {
        val ctx = appContext ?: return _isOnline.value
        val online = checkConnectivityNow(ctx)
        if (online) {
            offlineDebounceJob?.cancel()
            offlineDebounceJob = null
            _isOnline.value = true
        } else {
            _isOnline.value = false
        }
        return online
    }

    fun checkConnectivityNow(context: Context): Boolean {
        return try {
            val cm = context.getSystemService(Context.CONNECTIVITY_SERVICE) as? ConnectivityManager ?: return false
            val activeNetwork = cm.activeNetwork ?: return false
            val caps = cm.getNetworkCapabilities(activeNetwork) ?: return false
            caps.hasCapability(NetworkCapabilities.NET_CAPABILITY_INTERNET) &&
                (caps.hasTransport(NetworkCapabilities.TRANSPORT_WIFI) ||
                    caps.hasTransport(NetworkCapabilities.TRANSPORT_CELLULAR) ||
                    caps.hasTransport(NetworkCapabilities.TRANSPORT_ETHERNET) ||
                    caps.hasCapability(NetworkCapabilities.NET_CAPABILITY_VALIDATED))
        } catch (_: Exception) {
            false
        }
    }
}
