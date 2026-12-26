package com.ais.restroos.core.utils

object PhoneHelper {
    fun normalizeCountryCode(raw: String, fallback: String = "91"): String {
        val digits = raw.filter { it.isDigit() }.take(4)
        return digits.ifBlank { fallback }
    }

    fun normalizeWithCountryCode(countryCode: String, rawMobile: String): String {
        val digits = rawMobile.filter { it.isDigit() }
        if (digits.isBlank()) return ""
        val cc = normalizeCountryCode(countryCode)
        return if (digits.length > 10) {
            "+$digits"
        } else {
            "+$cc$digits"
        }
    }

    fun formatForWhatsApp(storedPhone: String, fallbackCountryCode: String = "91"): String {
        val digits = storedPhone.filter { it.isDigit() }
        if (digits.isBlank()) return ""
        return if (digits.length > 10) {
            digits
        } else {
            "${normalizeCountryCode(fallbackCountryCode)}$digits"
        }
    }

    fun formatForDisplay(storedPhone: String): String {
        val trimmed = storedPhone.trim()
        if (trimmed.isBlank()) return ""
        if (trimmed.startsWith("+")) return trimmed
        val digits = trimmed.filter { it.isDigit() }
        return if (digits.length == 10) "+91 $digits" else "+$digits"
    }

    fun splitCountryCodeAndLocal(storedPhone: String, fallbackCountryCode: String = "91"): Pair<String, String> {
        val digits = storedPhone.filter { it.isDigit() }
        if (digits.length > 10) {
            val local = digits.takeLast(10)
            val cc = digits.dropLast(10)
            return cc to local
        }
        return normalizeCountryCode(fallbackCountryCode) to digits
    }
}
