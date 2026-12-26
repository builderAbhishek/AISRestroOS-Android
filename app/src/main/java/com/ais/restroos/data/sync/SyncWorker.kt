package com.ais.restroos.data.sync

import android.content.Context
import androidx.work.CoroutineWorker
import androidx.work.WorkerParameters
import com.ais.restroos.core.network.NetworkMonitor
import com.ais.restroos.data.local.PreferencesManager
import com.ais.restroos.data.remote.RetrofitClient
import com.ais.restroos.data.repository.MenuRepository
import com.ais.restroos.data.repository.OrderRepository

class SyncWorker(
    private val appContext: Context,
    workerParams: WorkerParameters
) : CoroutineWorker(appContext, workerParams) {

    override suspend fun doWork(): Result {
        RetrofitClient.init(appContext)
        val token = PreferencesManager(appContext).getAuthToken()
            ?: PreferencesManager.getCachedToken(appContext)
        if (token.isNullOrBlank()) {
            return Result.success()
        }
        RetrofitClient.updateAuthToken(token)

        if (!NetworkMonitor.checkConnectivityNow(appContext)) {
            SyncManager.updateSyncState(SyncState.Error("Offline"))
            return Result.retry()
        }

        SyncManager.updateSyncState(SyncState.Syncing)
        return try {
            OrderRepository.fetchOrdersFromBackend()
            MenuRepository.fetchMenuItemsFromBackend()
            SyncManager.updateSyncState(SyncState.Synced(System.currentTimeMillis()))
            Result.success()
        } catch (e: Exception) {
            SyncManager.updateSyncState(SyncState.Error(e.localizedMessage ?: "Sync connection failed"))
            Result.retry()
        }
    }
}
