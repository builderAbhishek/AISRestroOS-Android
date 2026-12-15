package com.ais.restroos.data.remote

import com.ais.restroos.data.remote.dtos.ApiResponseWrapper
import com.ais.restroos.data.remote.dtos.SaveAdvanceRequest
import com.ais.restroos.data.remote.dtos.SaveAttendanceRequest
import com.ais.restroos.data.remote.dtos.StaffAdvanceDto
import com.ais.restroos.data.remote.dtos.StaffAttendanceItemDto
import com.ais.restroos.data.remote.dtos.StaffSalarySummaryDto
import com.ais.restroos.data.remote.dtos.ProcessBatchResponseDto
import com.ais.restroos.data.remote.dtos.SaveWhatsAppConfigRequest
import com.ais.restroos.data.remote.dtos.SendWhatsAppOfferRequest
import com.ais.restroos.data.remote.dtos.SendWhatsAppOfferResponseDto
import com.ais.restroos.data.remote.dtos.WhatsAppCampaignDto
import com.ais.restroos.data.remote.dtos.WhatsAppConfigDto
import com.ais.restroos.data.remote.dtos.WhatsAppTemplateDto
import com.ais.restroos.data.remote.dtos.WhatsAppTestResultDto
import com.ais.restroos.data.remote.dtos.WifiCredentialDto
import com.ais.restroos.data.remote.dtos.WifiListResponseDto
import com.ais.restroos.data.remote.dtos.AuthData
import com.ais.restroos.data.remote.dtos.BulkStockIssueDto
import com.ais.restroos.data.remote.dtos.BulkStockItemDto
import com.ais.restroos.data.remote.dtos.CategorySyncDto
import com.ais.restroos.data.remote.dtos.CreatePurchaseRequest
import com.ais.restroos.data.remote.dtos.CreateStaffRequest
import com.ais.restroos.data.remote.dtos.CustomerSyncDto
import com.ais.restroos.data.remote.dtos.IssueBulkStockRequest
import com.ais.restroos.data.remote.dtos.KhataEntryDto
import com.ais.restroos.data.remote.dtos.KhataRecordRequest
import com.ais.restroos.data.remote.dtos.DailyHisaabSummaryDto
import com.ais.restroos.data.remote.dtos.DeviceSyncDto
import com.ais.restroos.data.remote.dtos.ItemSalesReportDto
import com.ais.restroos.data.remote.dtos.LoginRequest
import com.ais.restroos.data.remote.dtos.MenuItemSyncDto
import com.ais.restroos.data.remote.dtos.OrderSyncDto
import com.ais.restroos.data.remote.dtos.PurchaseItemDto
import com.ais.restroos.data.remote.dtos.ReceiptSettingsDto
import com.ais.restroos.data.remote.dtos.RegisterRequest
import com.ais.restroos.data.remote.dtos.RestaurantProfileDto
import com.ais.restroos.data.remote.dtos.SalesReportSummaryDto
import com.ais.restroos.data.remote.dtos.SaveStaffDirectoryRequest
import com.ais.restroos.data.remote.dtos.StaffDirectoryMemberDto
import com.ais.restroos.data.remote.dtos.StaffListResponseDto
import com.ais.restroos.data.remote.dtos.StaffMemberDto
import com.ais.restroos.data.remote.dtos.StockReportDto
import com.ais.restroos.data.remote.dtos.SubscriptionDto
import com.ais.restroos.data.remote.dtos.SubscriptionPlanDto
import com.ais.restroos.data.remote.dtos.SyncPullResult
import com.ais.restroos.data.remote.dtos.SyncPushRequest
import com.ais.restroos.data.remote.dtos.SyncPushResult
import com.ais.restroos.data.remote.dtos.TableSyncDto
import com.ais.restroos.data.remote.dtos.UpdateRestaurantProfileRequest
import com.ais.restroos.domain.model.DashboardOverview
import okhttp3.MultipartBody
import okhttp3.RequestBody
import retrofit2.Response
import retrofit2.http.Body
import retrofit2.http.DELETE
import retrofit2.http.GET
import retrofit2.http.Header
import retrofit2.http.Multipart
import retrofit2.http.POST
import retrofit2.http.Part
import retrofit2.http.Path
import retrofit2.http.Query

interface RestroApiService {

    @GET("health")
    suspend fun healthCheck(): Response<ApiResponseWrapper<Map<String, String>>>

    @POST("auth/register")
    suspend fun register(
        @Body request: RegisterRequest
    ): Response<ApiResponseWrapper<AuthData>>

    @POST("auth/login")
    suspend fun login(
        @Body request: LoginRequest
    ): Response<ApiResponseWrapper<AuthData>>

    @POST("auth/logout")
    suspend fun logout(): Response<ApiResponseWrapper<Unit>>

    @GET("auth/me")
    suspend fun getMe(): Response<ApiResponseWrapper<AuthData>>

    @GET("categories")
    suspend fun getCategories(): Response<ApiResponseWrapper<List<CategorySyncDto>>>

    @POST("categories")
    suspend fun createCategory(
        @Body request: CategorySyncDto
    ): Response<ApiResponseWrapper<CategorySyncDto>>

    @GET("tables")
    suspend fun getTables(): Response<ApiResponseWrapper<List<TableSyncDto>>>

    @POST("tables")
    suspend fun createTable(
        @Body request: TableSyncDto
    ): Response<ApiResponseWrapper<TableSyncDto>>

    @GET("menu-items")
    suspend fun getMenuItems(): Response<ApiResponseWrapper<List<MenuItemSyncDto>>>

    @POST("menu-items")
    suspend fun createMenuItem(
        @Body request: MenuItemSyncDto
    ): Response<ApiResponseWrapper<MenuItemSyncDto>>

    @Multipart
    @POST("menu-items/upload-image")
    suspend fun uploadItemImage(
        @Part image: MultipartBody.Part,
        @Part("item_id") itemId: RequestBody? = null,
        @Part("old_image_url") oldImageUrl: RequestBody? = null
    ): Response<ApiResponseWrapper<Map<String, String>>>

    @retrofit2.http.DELETE("menu-items/{id}")
    suspend fun deleteMenuItem(
        @retrofit2.http.Path("id") id: String
    ): Response<ApiResponseWrapper<Any>>

    @GET("customers")
    suspend fun getCustomers(): Response<ApiResponseWrapper<List<CustomerSyncDto>>>

    @POST("customers")
    suspend fun saveCustomer(
        @Body request: CustomerSyncDto
    ): Response<ApiResponseWrapper<CustomerSyncDto>>

    @GET("customers/khata")
    suspend fun getKhataLedger(
        @Query("mobile") mobile: String? = null
    ): Response<ApiResponseWrapper<List<KhataEntryDto>>>

    @POST("customers/khata")
    suspend fun recordKhataEntry(
        @Body request: KhataRecordRequest
    ): Response<ApiResponseWrapper<Map<String, Any?>>>

    @DELETE("customers/khata")
    suspend fun deleteKhataCustomer(
        @Query("mobile_number") mobileNumber: String
    ): Response<ApiResponseWrapper<Any?>>

    @DELETE("customers/{id}")
    suspend fun deleteCustomer(
        @Path("id") id: String
    ): Response<ApiResponseWrapper<Any?>>

    @POST("customers")
    suspend fun createCustomer(
        @Body request: CustomerSyncDto
    ): Response<ApiResponseWrapper<CustomerSyncDto>>

    @GET("orders")
    suspend fun getOrders(
        @Query("status") status: String? = null
    ): Response<ApiResponseWrapper<List<OrderSyncDto>>>

    @POST("orders")
    suspend fun createOrder(
        @Body request: OrderSyncDto
    ): Response<ApiResponseWrapper<OrderSyncDto>>

    @POST("orders/item/cancel")
    suspend fun cancelOrder(
        @Query("id") id: String
    ): Response<ApiResponseWrapper<Any?>>

    @retrofit2.http.DELETE("orders")
    suspend fun clearOrders(): Response<ApiResponseWrapper<Any?>>

    @retrofit2.http.DELETE("orders/item")
    suspend fun softDeleteOrder(
        @Query("id") id: String,
        @Query("order_id") queryId: String = id
    ): Response<ApiResponseWrapper<Any?>>

    @POST("sync/push")
    suspend fun pushSync(
        @Header("X-Idempotency-Key") idempotencyKey: String,
        @Body request: SyncPushRequest
    ): Response<ApiResponseWrapper<SyncPushResult>>

    @GET("sync/pull")
    suspend fun pullSync(
        @Query("cursor") cursor: Long
    ): Response<ApiResponseWrapper<SyncPullResult>>

    @GET("reports/sales")
    suspend fun getSalesReport(): Response<ApiResponseWrapper<SalesReportSummaryDto>>

    @GET("reports/itemized")
    suspend fun getItemSalesReport(): Response<ApiResponseWrapper<List<ItemSalesReportDto>>>

    @GET("reports/stock")
    suspend fun getStockReport(): Response<ApiResponseWrapper<StockReportDto>>

    @GET("branches/{branchId}/overview")
    suspend fun getDashboardOverview(
        @Path("branchId") branchId: String
    ): Response<DashboardOverview>

    @GET("devices")
    suspend fun getDevices(): Response<ApiResponseWrapper<List<DeviceSyncDto>>>

    @POST("devices")
    suspend fun createDevice(
        @Body request: DeviceSyncDto
    ): Response<ApiResponseWrapper<DeviceSyncDto>>

    // --- DAILY PURCHASES & EXPENSE ENDPOINTS ---
    @GET("inventory/purchases")
    suspend fun getPurchases(
        @Query("date") date: String? = null,
        @Query("from_date") fromDate: String? = null,
        @Query("to_date") toDate: String? = null,
        @Query("vendor") vendor: String? = null
    ): Response<ApiResponseWrapper<List<PurchaseItemDto>>>

    @POST("inventory/purchases")
    suspend fun createPurchase(
        @Body request: CreatePurchaseRequest
    ): Response<ApiResponseWrapper<PurchaseItemDto>>

    @DELETE("inventory/purchases/{id}")
    suspend fun deletePurchase(
        @Path("id") id: String,
        @Query("id") queryId: String = id
    ): Response<ApiResponseWrapper<Unit>>

    @GET("inventory/daily-summary")
    suspend fun getDailySummary(
        @Query("date") date: String? = null
    ): Response<ApiResponseWrapper<DailyHisaabSummaryDto>>

    // --- BULK STORE STOCK & STAFF ISSUE TRACKER ---
    @GET("inventory/bulk-stock")
    suspend fun getBulkStock(): Response<ApiResponseWrapper<List<BulkStockItemDto>>>

    @POST("inventory/bulk-stock/issue")
    suspend fun issueBulkStock(
        @Body request: IssueBulkStockRequest
    ): Response<ApiResponseWrapper<BulkStockIssueDto>>

    @GET("inventory/bulk-stock/issues")
    suspend fun getBulkStockIssues(
        @Query("bulk_item_id") bulkItemId: String? = null,
        @Query("staff") staff: String? = null,
        @Query("date") date: String? = null
    ): Response<ApiResponseWrapper<List<BulkStockIssueDto>>>

    @DELETE("inventory/bulk-stock/{id}")
    suspend fun deleteBulkStock(
        @Path("id") id: String
    ): Response<ApiResponseWrapper<Any?>>

    @DELETE("inventory/bulk-stock/issues/{id}")
    suspend fun deleteBulkStockIssue(
        @Path("id") id: String
    ): Response<ApiResponseWrapper<Any?>>

    // --- RESTAURANT PROFILE, STAFF & SUBSCRIPTION PLANS ---
    @GET("restaurant/profile")
    suspend fun getRestaurantProfile(): Response<ApiResponseWrapper<RestaurantProfileDto>>

    @POST("restaurant/profile")
    suspend fun updateRestaurantProfile(
        @Body request: UpdateRestaurantProfileRequest
    ): Response<ApiResponseWrapper<RestaurantProfileDto>>

    @GET("staff")
    suspend fun getStaffList(): Response<ApiResponseWrapper<StaffListResponseDto>>

    @POST("staff")
    suspend fun createStaff(
        @Body request: CreateStaffRequest
    ): Response<ApiResponseWrapper<StaffMemberDto>>

    @DELETE("staff/{id}")
    suspend fun deleteStaff(
        @Path("id") id: String,
        @Query("id") queryId: String = id
    ): Response<ApiResponseWrapper<Any?>>

    // --- STAFF DIRECTORY (NAME, MOBILE, SALARY, DETAILS) ---
    @GET("staff-directory")
    suspend fun getStaffDirectory(): Response<ApiResponseWrapper<List<StaffDirectoryMemberDto>>>

    @POST("staff-directory")
    suspend fun saveStaffDirectoryMember(
        @Body request: SaveStaffDirectoryRequest
    ): Response<ApiResponseWrapper<StaffDirectoryMemberDto>>

    @DELETE("staff-directory/{id}")
    suspend fun deleteStaffDirectoryMember(
        @Path("id") id: String,
        @Query("id") queryId: String = id
    ): Response<ApiResponseWrapper<Any?>>

    @GET("subscriptions")
    suspend fun getActiveSubscription(): Response<ApiResponseWrapper<SubscriptionDto>>

    @GET("subscription-plans")
    suspend fun getSubscriptionPlans(): Response<ApiResponseWrapper<List<SubscriptionPlanDto>>>

    // --- RECEIPT & PRINTER CUSTOMIZATION ---
    @GET("printer-settings")
    suspend fun getReceiptSettings(): Response<ApiResponseWrapper<ReceiptSettingsDto>>

    @POST("printer-settings")
    suspend fun saveReceiptSettings(
        @Body request: ReceiptSettingsDto
    ): Response<ApiResponseWrapper<ReceiptSettingsDto>>

    @Multipart
    @POST("printer-settings/qr")
    suspend fun uploadReceiptQr(
        @Part image: MultipartBody.Part
    ): Response<ApiResponseWrapper<Map<String, String>>>

    // --- WHATSAPP CLOUD API MARKETING ---
    @GET("whatsapp/config")
    suspend fun getWhatsAppConfig(): Response<ApiResponseWrapper<WhatsAppConfigDto>>

    @POST("whatsapp/config")
    suspend fun saveWhatsAppConfig(
        @Body request: SaveWhatsAppConfigRequest
    ): Response<ApiResponseWrapper<WhatsAppConfigDto>>

    @POST("whatsapp/test")
    suspend fun testWhatsAppConnection(): Response<ApiResponseWrapper<WhatsAppTestResultDto>>

    @GET("whatsapp/templates")
    suspend fun getWhatsAppTemplates(): Response<ApiResponseWrapper<List<WhatsAppTemplateDto>>>

    @GET("whatsapp/campaigns")
    suspend fun getWhatsAppCampaigns(): Response<ApiResponseWrapper<List<WhatsAppCampaignDto>>>

    @POST("whatsapp/campaigns/send")
    suspend fun sendWhatsAppOffer(
        @Body request: SendWhatsAppOfferRequest
    ): Response<ApiResponseWrapper<SendWhatsAppOfferResponseDto>>

    @POST("whatsapp/campaigns/{id}/process")
    suspend fun processWhatsAppCampaignBatch(
        @Path("id") id: String
    ): Response<ApiResponseWrapper<ProcessBatchResponseDto>>

    // --- RESTAURANT WI-FI QR & CREDENTIALS ---
    @GET("wifi")
    suspend fun getWifiCredentials(): Response<ApiResponseWrapper<WifiListResponseDto>>

    @Multipart
    @POST("wifi")
    suspend fun saveWifiCredential(
        @Part("id") id: RequestBody,
        @Part("ssid") ssid: RequestBody,
        @Part("password") password: RequestBody,
        @Part("remove_qr") removeQr: RequestBody,
        @Part qrImage: MultipartBody.Part?
    ): Response<ApiResponseWrapper<WifiCredentialDto>>

    @DELETE("wifi/{id}")
    suspend fun deleteWifiCredential(
        @Path("id") id: String
    ): Response<ApiResponseWrapper<Any?>>

    // --- STAFF ATTENDANCE, ADVANCES & MONTHLY SALARY ---
    @GET("staff-attendance")
    suspend fun getStaffAttendance(
        @Query("date") date: String
    ): Response<ApiResponseWrapper<List<StaffAttendanceItemDto>>>

    @POST("staff-attendance")
    suspend fun saveStaffAttendance(
        @Body request: SaveAttendanceRequest
    ): Response<ApiResponseWrapper<Any?>>

    @GET("staff-advances")
    suspend fun getStaffAdvances(
        @Query("month") month: String
    ): Response<ApiResponseWrapper<List<StaffAdvanceDto>>>

    @POST("staff-advances")
    suspend fun saveStaffAdvance(
        @Body request: SaveAdvanceRequest
    ): Response<ApiResponseWrapper<StaffAdvanceDto>>

    @DELETE("staff-advances/{id}")
    suspend fun deleteStaffAdvance(
        @Path("id") id: String
    ): Response<ApiResponseWrapper<Any?>>

    @GET("staff-salary")
    suspend fun getStaffSalaryReport(
        @Query("month") month: String
    ): Response<ApiResponseWrapper<List<StaffSalarySummaryDto>>>
}