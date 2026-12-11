package com.ais.restroos.data.repository

import com.ais.restroos.data.remote.RetrofitClient
import com.ais.restroos.data.remote.dtos.BulkStockIssueDto
import com.ais.restroos.data.remote.dtos.BulkStockItemDto
import com.ais.restroos.data.remote.dtos.IssueBulkStockRequest
import com.ais.restroos.data.remote.dtos.StaffMemberDto
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.withContext

/**
 * Online-only repository for Bulk Store Stock & Staff Issue Tracking.
 */
object BulkStockRepository {

    private val _bulkItems = MutableStateFlow<List<BulkStockItemDto>>(emptyList())
    val bulkItems: StateFlow<List<BulkStockItemDto>> = _bulkItems.asStateFlow()

    private val _issues = MutableStateFlow<List<BulkStockIssueDto>>(emptyList())
    val issues: StateFlow<List<BulkStockIssueDto>> = _issues.asStateFlow()

    private val _staffMembers = MutableStateFlow<List<StaffMemberDto>>(emptyList())
    val staffMembers: StateFlow<List<StaffMemberDto>> = _staffMembers.asStateFlow()

    private val _isLoading = MutableStateFlow(false)
    val isLoading: StateFlow<Boolean> = _isLoading.asStateFlow()

    private val _errorMessage = MutableStateFlow<String?>(null)
    val errorMessage: StateFlow<String?> = _errorMessage.asStateFlow()

    suspend fun loadAll(
        bulkItemId: String? = null,
        staff: String? = null,
        date: String? = null
    ) = withContext(Dispatchers.IO) {
        _isLoading.value = true
        _errorMessage.value = null
        try {
            val api = RetrofitClient.apiService

            val stockResp = api.getBulkStock()
            if (stockResp.isSuccessful && stockResp.body()?.status == "success") {
                _bulkItems.value = stockResp.body()?.data ?: emptyList()
            } else {
                _errorMessage.value = stockResp.body()?.message ?: "Failed to load bulk stock"
            }

            val issuesResp = api.getBulkStockIssues(
                bulkItemId = bulkItemId,
                staff = staff,
                date = date
            )
            if (issuesResp.isSuccessful && issuesResp.body()?.status == "success") {
                _issues.value = issuesResp.body()?.data ?: emptyList()
            }

            val staffResp = api.getStaffList()
            if (staffResp.isSuccessful && staffResp.body()?.status == "success") {
                _staffMembers.value = staffResp.body()?.data?.staff ?: emptyList()
            }
        } catch (e: Exception) {
            _errorMessage.value = "Network error: ${e.localizedMessage ?: "Unable to connect to server"}"
        } finally {
            _isLoading.value = false
        }
    }

    suspend fun issueStock(request: IssueBulkStockRequest): Result<BulkStockIssueDto> = withContext(Dispatchers.IO) {
        try {
            val resp = RetrofitClient.apiService.issueBulkStock(request)
            val body = resp.body()
            if (resp.isSuccessful && body?.status == "success" && body.data != null) {
                loadAll()
                Result.success(body.data)
            } else {
                val msg = body?.message ?: "Failed to issue stock (${resp.code()})"
                Result.failure(IllegalStateException(msg))
            }
        } catch (e: Exception) {
            Result.failure(IllegalStateException("Network error: ${e.localizedMessage ?: "Check internet connection"}"))
        }
    }

    suspend fun deleteBulkStock(id: String): Result<Unit> = withContext(Dispatchers.IO) {
        try {
            val resp = RetrofitClient.apiService.deleteBulkStock(id)
            if (resp.isSuccessful && resp.body()?.status == "success") {
                loadAll()
                Result.success(Unit)
            } else {
                Result.failure(IllegalStateException(resp.body()?.message ?: "Failed to delete stock item (${resp.code()})"))
            }
        } catch (e: Exception) {
            Result.failure(IllegalStateException("Network error: ${e.localizedMessage ?: "Check internet connection"}"))
        }
    }

    suspend fun deleteBulkStockIssue(id: String): Result<Unit> = withContext(Dispatchers.IO) {
        try {
            val resp = RetrofitClient.apiService.deleteBulkStockIssue(id)
            if (resp.isSuccessful && resp.body()?.status == "success") {
                loadAll()
                Result.success(Unit)
            } else {
                Result.failure(IllegalStateException(resp.body()?.message ?: "Failed to delete issue (${resp.code()})"))
            }
        } catch (e: Exception) {
            Result.failure(IllegalStateException("Network error: ${e.localizedMessage ?: "Check internet connection"}"))
        }
    }
}
