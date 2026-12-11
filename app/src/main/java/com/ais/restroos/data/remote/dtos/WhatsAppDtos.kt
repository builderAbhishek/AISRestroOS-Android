package com.ais.restroos.data.remote.dtos

import com.google.gson.annotations.SerializedName

data class WhatsAppConfigDto(
    @SerializedName("is_configured") val isConfigured: Boolean = false,
    @SerializedName("phone_number_id") val phoneNumberId: String = "",
    @SerializedName("waba_id") val wabaId: String = "",
    @SerializedName("verify_token") val verifyToken: String = "aisrestro_wa_webhook",
    @SerializedName("default_country_code") val defaultCountryCode: String = "91",
    @SerializedName("has_access_token") val hasAccessToken: Boolean = false,
    @SerializedName("token_preview") val tokenPreview: String = "",
    @SerializedName("is_active") val isActive: Boolean = true,
    @SerializedName("total_customers") val totalCustomers: Int = 0,
    @SerializedName("regular_customers") val regularCustomers: Int = 0
)

data class SaveWhatsAppConfigRequest(
    @SerializedName("phone_number_id") val phoneNumberId: String,
    @SerializedName("waba_id") val wabaId: String,
    @SerializedName("access_token") val accessToken: String,
    @SerializedName("default_country_code") val defaultCountryCode: String = "91",
    @SerializedName("is_active") val isActive: Boolean = true
)

data class WhatsAppTestResultDto(
    @SerializedName("verified_name") val verifiedName: String = "",
    @SerializedName("display_phone_number") val displayPhoneNumber: String = "",
    @SerializedName("quality_rating") val qualityRating: String = ""
)

data class WhatsAppTemplateDto(
    @SerializedName("name") val name: String = "",
    @SerializedName("language") val language: String = "en",
    @SerializedName("category") val category: String = "",
    @SerializedName("status") val status: String = "",
    @SerializedName("body_text") val bodyText: String = "",
    @SerializedName("param_count") val paramCount: Int = 0,
    @SerializedName("param_names") val paramNames: List<String> = emptyList()
)

data class WhatsAppCampaignDto(
    @SerializedName("id") val id: String = "",
    @SerializedName("campaign_name") val campaignName: String = "",
    @SerializedName("template_name") val templateName: String = "",
    @SerializedName("language_code") val languageCode: String = "en",
    @SerializedName("offer_message") val offerMessage: String = "",
    @SerializedName("promo_code") val promoCode: String = "",
    @SerializedName("audience_type") val audienceType: String = "ALL",
    @SerializedName("total_recipients") val totalRecipients: Int = 0,
    @SerializedName("sent_count") val sentCount: Int = 0,
    @SerializedName("failed_count") val failedCount: Int = 0,
    @SerializedName("status") val status: String = "",
    @SerializedName("last_error") val lastError: String = "",
    @SerializedName("created_at") val createdAt: String = ""
)

data class SendWhatsAppOfferRequest(
    @SerializedName("campaign_name") val campaignName: String,
    @SerializedName("template_name") val templateName: String,
    @SerializedName("language_code") val languageCode: String = "en",
    @SerializedName("offer_message") val offerMessage: String,
    @SerializedName("template_params") val templateParams: Map<String, String> = emptyMap(),
    @SerializedName("audience_type") val audienceType: String = "ALL",
    @SerializedName("test_phone") val testPhone: String = "",
    @SerializedName("param_count") val paramCount: Int = 0
)

data class SendWhatsAppOfferResponseDto(
    @SerializedName("campaign") val campaign: WhatsAppCampaignDto? = null,
    @SerializedName("last_error") val lastError: String? = null,
    @SerializedName("queued_left") val queuedLeft: Int = 0
)

data class ProcessBatchResponseDto(
    @SerializedName("sent") val sent: Int = 0,
    @SerializedName("failed") val failed: Int = 0,
    @SerializedName("queued_left") val queuedLeft: Int = 0,
    @SerializedName("last_error") val lastError: String? = null
)
