# AISRestroOS ProGuard / R8 Rules

# Keep Kotlin Metadata & Coroutines
-keepattributes Signature,InnerClasses,EnclosingMethod,RuntimeVisibleAnnotations,RuntimeVisibleParameterAnnotations,*Annotation*
-keepclassmembers class kotlinx.coroutines.** { *; }
-dontwarn kotlinx.coroutines.**

# Keep Gson & TypeToken (required for R8 full mode)
-keep class com.google.gson.reflect.TypeToken { *; }
-keep class * extends com.google.gson.reflect.TypeToken
-keep class com.google.gson.stream.** { *; }
-dontwarn sun.misc.**

# Keep Gson & Retrofit DTOs / Domain Models / API Service so JSON serialization & deserialization never breaks
-keep interface com.ais.restroos.data.remote.RestroApiService { *; }
-keep class com.ais.restroos.data.remote.dtos.** { *; }
-keep class com.ais.restroos.domain.model.** { *; }
-keepclassmembers class * {
    @com.google.gson.annotations.SerializedName <fields>;
}

# Retrofit2 & OkHttp3
-keepattributes Exceptions,Signature
-keep class retrofit2.** { *; }
-dontwarn retrofit2.**
-dontwarn okhttp3.**
-dontwarn okio.**
-keepclasseswithmembers class * {
    @retrofit2.http.* <methods>;
}

# Room Database (including WorkManager's internal WorkDatabase_Impl)
-keep class androidx.room.** { *; }
-dontwarn androidx.room.**
-keep class com.ais.restroos.data.local.entities.** { *; }
-keep class com.ais.restroos.data.local.dao.** { *; }
-keep class * extends androidx.room.RoomDatabase { *; }
-keep class androidx.work.impl.WorkDatabase_Impl { *; }

# Strip debug logs in Release builds
-assumenosideeffects class android.util.Log {
    public static boolean isLoggable(java.lang.String, int);
    public static int v(...);
    public static int d(...);
    public static int i(...);
}
