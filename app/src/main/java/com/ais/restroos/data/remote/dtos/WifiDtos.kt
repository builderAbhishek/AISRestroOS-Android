package com.ais.restroos.data.remote.dtos

import com.google.gson.annotations.SerializedName

data class WifiCredentialDto(
    @SerializedName("id") val id: String = "",
    @SerializedName("ssid") val ssid: String = "",
    @SerializedName("password") val password: String = "",
    @SerializedName("qr_image_url") val qrImageUrl: String = "",
    @SerializedName("is_active") val isActive: Boolean = true,
    @SerializedName("created_at") val createdAt: String = ""
)

data class WifiListResponseDto(
    @SerializedName("items") val items: List<WifiCredentialDto> = emptyList(),
    @SerializedName("count") val count: Int = 0,
    @SerializedName("max_limit") val maxLimit: Int = 1
)
