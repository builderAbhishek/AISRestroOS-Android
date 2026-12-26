package com.ais.restroos.core.utils

import android.content.Context
import android.content.Intent
import android.graphics.Canvas
import android.graphics.Color
import android.graphics.Paint
import android.graphics.Typeface
import android.graphics.pdf.PdfDocument
import android.net.Uri
import android.widget.Toast
import androidx.core.content.FileProvider
import com.ais.restroos.domain.model.ClosedOrder
import java.io.File
import java.io.FileOutputStream
import java.net.URLEncoder
import java.text.DecimalFormat
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale

object DigitalBillShareHelper {

    private val moneyFmt = DecimalFormat("#,##0.00")
    private val dateFmt = SimpleDateFormat("dd MMM yyyy, hh:mm a", Locale.getDefault())

    fun buildFormattedBillText(order: ClosedOrder, restaurantName: String): String {
        val sb = StringBuilder()
        sb.append("*").append(restaurantName.ifBlank { "Restaurant" }).append("*\n")
        sb.append("--------------------------------\n")
        sb.append("Bill No: ").append(order.invoiceNumber).append("\n")
        sb.append("Date: ").append(dateFmt.format(Date(order.completedTimestamp))).append("\n")
        val typeLabel = when {
            !order.tableNumber.isNullOrBlank() -> "Table ${order.tableNumber} (${order.orderType})"
            else -> order.orderType
        }
        sb.append("Order: ").append(typeLabel).append("\n")
        if (!order.customerName.isNullOrBlank()) {
            sb.append("Customer: ").append(order.customerName)
            if (!order.customerPhone.isNullOrBlank()) {
                sb.append(" (").append(PhoneHelper.formatForDisplay(order.customerPhone)).append(")")
            }
            sb.append("\n")
        }
        sb.append("--------------------------------\n")
        order.items.forEach { item ->
            sb.append("${item.quantity}x ${item.name}  —  ₹${moneyFmt.format(item.lineTotal)}\n")
        }
        sb.append("--------------------------------\n")
        if (order.subtotal > 0.0 && (order.discountAmount > 0.0 || order.taxAmount > 0.0 || order.serviceCharge > 0.0)) {
            sb.append("Subtotal: ₹${moneyFmt.format(order.subtotal)}\n")
        }
        if (order.discountAmount > 0.0) {
            sb.append("Discount: -₹${moneyFmt.format(order.discountAmount)}\n")
        }
        if (order.taxAmount > 0.0) {
            sb.append("Tax: ₹${moneyFmt.format(order.taxAmount)}\n")
        }
        if (order.serviceCharge > 0.0) {
            sb.append("Service Charge: ₹${moneyFmt.format(order.serviceCharge)}\n")
        }
        sb.append("*Grand Total: ₹${moneyFmt.format(order.totalAmount)}*\n")
        sb.append("Payment Mode: ${order.paymentMethod}\n")
        sb.append("--------------------------------\n")
        sb.append("Thank you for dining with us!")
        return sb.toString()
    }

    fun shareBillText(context: Context, order: ClosedOrder, restaurantName: String) {
        val text = buildFormattedBillText(order, restaurantName)
        val intent = Intent(Intent.ACTION_SEND).apply {
            type = "text/plain"
            putExtra(Intent.EXTRA_SUBJECT, "Bill ${order.invoiceNumber} - $restaurantName")
            putExtra(Intent.EXTRA_TEXT, text)
        }
        try {
            context.startActivity(Intent.createChooser(intent, "Share Digital Bill"))
        } catch (_: Exception) {
            Toast.makeText(context, "No app available to share bill", Toast.LENGTH_SHORT).show()
        }
    }

    fun shareBillOnWhatsApp(context: Context, order: ClosedOrder, restaurantName: String) {
        val text = buildFormattedBillText(order, restaurantName)
        val phoneDigits = order.customerPhone?.let { PhoneHelper.formatForWhatsApp(it) }.orEmpty()
        try {
            if (phoneDigits.length >= 10) {
                val url = "https://wa.me/$phoneDigits?text=${URLEncoder.encode(text, "UTF-8")}"
                context.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(url)))
            } else {
                val waIntent = Intent(Intent.ACTION_SEND).apply {
                    type = "text/plain"
                    setPackage("com.whatsapp")
                    putExtra(Intent.EXTRA_TEXT, text)
                }
                try {
                    context.startActivity(waIntent)
                } catch (_: Exception) {
                    shareBillText(context, order, restaurantName)
                }
            }
        } catch (_: Exception) {
            shareBillText(context, order, restaurantName)
        }
    }

    fun shareBillAsPdf(context: Context, order: ClosedOrder, restaurantName: String) {
        try {
            val billsDir = File(context.cacheDir, "bills").apply { mkdirs() }
            val safeInvoice = order.invoiceNumber.replace(Regex("[^A-Za-z0-9_-]"), "_")
            val pdfFile = File(billsDir, "Bill_$safeInvoice.pdf")

            val pageWidth = 380
            val estimatedHeight = (300 + (order.items.size * 22)).coerceAtLeast(420)
            val pdfDocument = PdfDocument()
            val pageInfo = PdfDocument.PageInfo.Builder(pageWidth, estimatedHeight, 1).create()
            val page = pdfDocument.startPage(pageInfo)
            val canvas: Canvas = page.canvas

            val titlePaint = Paint().apply {
                color = Color.BLACK
                textSize = 15f
                typeface = Typeface.create(Typeface.DEFAULT, Typeface.BOLD)
                textAlign = Paint.Align.CENTER
            }
            val subPaint = Paint().apply {
                color = Color.DKGRAY
                textSize = 10f
                textAlign = Paint.Align.CENTER
            }
            val bodyPaint = Paint().apply {
                color = Color.BLACK
                textSize = 10.5f
                textAlign = Paint.Align.LEFT
            }
            val rightPaint = Paint().apply {
                color = Color.BLACK
                textSize = 10.5f
                textAlign = Paint.Align.RIGHT
            }
            val boldLeftPaint = Paint(bodyPaint).apply {
                typeface = Typeface.create(Typeface.DEFAULT, Typeface.BOLD)
                textSize = 12f
            }
            val boldRightPaint = Paint(rightPaint).apply {
                typeface = Typeface.create(Typeface.DEFAULT, Typeface.BOLD)
                textSize = 12f
            }
            val linePaint = Paint().apply {
                color = Color.GRAY
                strokeWidth = 1f
            }

            var y = 28f
            val centerX = pageWidth / 2f
            val leftMargin = 20f
            val rightMargin = pageWidth - 20f

            canvas.drawText(restaurantName.ifBlank { "Restaurant" }, centerX, y, titlePaint)
            y += 16f
            canvas.drawText("DIGITAL RECEIPT", centerX, y, subPaint)
            y += 14f
            canvas.drawLine(leftMargin, y, rightMargin, y, linePaint)
            y += 16f

            canvas.drawText("Bill No: ${order.invoiceNumber}", leftMargin, y, bodyPaint)
            y += 14f
            canvas.drawText("Date: ${dateFmt.format(Date(order.completedTimestamp))}", leftMargin, y, bodyPaint)
            y += 14f
            val orderLabel = if (!order.tableNumber.isNullOrBlank()) {
                "Table ${order.tableNumber} (${order.orderType})"
            } else {
                order.orderType
            }
            canvas.drawText("Order: $orderLabel", leftMargin, y, bodyPaint)
            y += 14f
            if (!order.customerName.isNullOrBlank()) {
                val custLine = if (!order.customerPhone.isNullOrBlank()) {
                    "Customer: ${order.customerName} (${PhoneHelper.formatForDisplay(order.customerPhone)})"
                } else {
                    "Customer: ${order.customerName}"
                }
                canvas.drawText(custLine, leftMargin, y, bodyPaint)
                y += 14f
            }

            canvas.drawLine(leftMargin, y, rightMargin, y, linePaint)
            y += 15f
            canvas.drawText("ITEM", leftMargin, y, boldLeftPaint)
            canvas.drawText("AMOUNT", rightMargin, y, boldRightPaint)
            y += 8f
            canvas.drawLine(leftMargin, y, rightMargin, y, linePaint)
            y += 16f

            order.items.forEach { item ->
                val itemLabel = "${item.quantity}x ${item.name}"
                val truncated = if (itemLabel.length > 34) itemLabel.take(31) + "..." else itemLabel
                canvas.drawText(truncated, leftMargin, y, bodyPaint)
                canvas.drawText("₹${moneyFmt.format(item.lineTotal)}", rightMargin, y, rightPaint)
                y += 16f
            }

            y += 4f
            canvas.drawLine(leftMargin, y, rightMargin, y, linePaint)
            y += 16f

            if (order.subtotal > 0.0 && (order.discountAmount > 0.0 || order.taxAmount > 0.0 || order.serviceCharge > 0.0)) {
                canvas.drawText("Subtotal", leftMargin, y, bodyPaint)
                canvas.drawText("₹${moneyFmt.format(order.subtotal)}", rightMargin, y, rightPaint)
                y += 15f
            }
            if (order.discountAmount > 0.0) {
                canvas.drawText("Discount", leftMargin, y, bodyPaint)
                canvas.drawText("-₹${moneyFmt.format(order.discountAmount)}", rightMargin, y, rightPaint)
                y += 15f
            }
            if (order.taxAmount > 0.0) {
                canvas.drawText("Tax", leftMargin, y, bodyPaint)
                canvas.drawText("₹${moneyFmt.format(order.taxAmount)}", rightMargin, y, rightPaint)
                y += 15f
            }
            if (order.serviceCharge > 0.0) {
                canvas.drawText("Service Charge", leftMargin, y, bodyPaint)
                canvas.drawText("₹${moneyFmt.format(order.serviceCharge)}", rightMargin, y, rightPaint)
                y += 15f
            }

            canvas.drawLine(leftMargin, y, rightMargin, y, linePaint)
            y += 18f
            canvas.drawText("GRAND TOTAL", leftMargin, y, boldLeftPaint)
            canvas.drawText("₹${moneyFmt.format(order.totalAmount)}", rightMargin, y, boldRightPaint)
            y += 16f
            canvas.drawText("Payment: ${order.paymentMethod}", leftMargin, y, bodyPaint)
            y += 22f
            canvas.drawText("Thank you for dining with us!", centerX, y, subPaint)

            pdfDocument.finishPage(page)
            FileOutputStream(pdfFile).use { out ->
                pdfDocument.writeTo(out)
            }
            pdfDocument.close()

            val uri = FileProvider.getUriForFile(context, "${context.packageName}.fileprovider", pdfFile)
            val shareIntent = Intent(Intent.ACTION_SEND).apply {
                type = "application/pdf"
                putExtra(Intent.EXTRA_STREAM, uri)
                putExtra(Intent.EXTRA_SUBJECT, "Bill ${order.invoiceNumber} - $restaurantName")
                addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
            }
            context.startActivity(Intent.createChooser(shareIntent, "Share PDF Bill"))
        } catch (e: Exception) {
            Toast.makeText(context, "Unable to generate PDF: ${e.message}", Toast.LENGTH_SHORT).show()
        }
    }
}
