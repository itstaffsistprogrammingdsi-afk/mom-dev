package id.mom.notulensi;

import android.Manifest;
import android.content.ContentResolver;
import android.content.ContentValues;
import android.content.Context;
import android.content.pm.PackageManager;
import android.media.MediaScannerConnection;
import android.net.Uri;
import android.os.Build;
import android.os.Environment;
import android.provider.MediaStore;
import android.util.Base64;
import android.webkit.CookieManager;
import com.getcapacitor.JSObject;
import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;
import com.getcapacitor.annotation.Permission;
import com.getcapacitor.annotation.PermissionCallback;
import java.io.ByteArrayInputStream;
import java.io.File;
import java.io.FileOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.util.Locale;

@CapacitorPlugin(
    name = "MediaStoreSaver",
    permissions = {
        @Permission(strings = { Manifest.permission.WRITE_EXTERNAL_STORAGE }, alias = "storage")
    }
)
public class MediaStoreSaverPlugin extends Plugin {

    private static final int CONNECT_TIMEOUT_MS = 15000;
    private static final int READ_TIMEOUT_MS = 30000;

    @PluginMethod
    public void downloadAndSave(final PluginCall call) {
        final String rawUrl = call.getString("url");

        if (rawUrl == null || rawUrl.trim().isEmpty()) {
            call.reject("URL file wajib diisi.");
            return;
        }

        if (Build.VERSION.SDK_INT <= Build.VERSION_CODES.P
            && getContext().checkSelfPermission(Manifest.permission.WRITE_EXTERNAL_STORAGE) != PackageManager.PERMISSION_GRANTED) {
            requestPermissionForAlias("storage", call, "storagePermissionCallback");
            return;
        }

        new Thread(() -> downloadToDevice(call, rawUrl)).start();
    }

    @PermissionCallback
    private void storagePermissionCallback(PluginCall call) {
        if (getContext().checkSelfPermission(Manifest.permission.WRITE_EXTERNAL_STORAGE) == PackageManager.PERMISSION_GRANTED) {
            final String rawUrl = call.getString("url");

            if (rawUrl == null || rawUrl.trim().isEmpty()) {
                call.reject("URL file wajib diisi.");
                return;
            }

            new Thread(() -> downloadToDevice(call, rawUrl)).start();
            return;
        }

        call.reject("Izin penyimpanan diperlukan untuk menyimpan file di perangkat Android ini.");
    }

    @PluginMethod
    public void saveBase64(final PluginCall call) {
        final String base64 = call.getString("base64");
        final String fileName = sanitizeFileName(call.getString("fileName"));
        final String mimeType = resolveMimeType(call.getString("mimeType"));
        final String category = resolveCategory(call.getString("category"), mimeType);

        if (base64 == null || base64.trim().isEmpty()) {
            call.reject("Data file kosong.");
            return;
        }

        if (Build.VERSION.SDK_INT <= Build.VERSION_CODES.P
            && getContext().checkSelfPermission(Manifest.permission.WRITE_EXTERNAL_STORAGE) != PackageManager.PERMISSION_GRANTED) {
            requestPermissionForAlias("storage", call, "storagePermissionCallbackBase64");
            return;
        }

        new Thread(() -> {
            try {
                byte[] bytes = Base64.decode(base64, Base64.DEFAULT);

                try (InputStream input = new ByteArrayInputStream(bytes)) {
                    saveStream(call, input, -1, fileName, mimeType, category, call.getString("album"));
                }
            } catch (Exception exception) {
                call.reject("Gagal menyimpan file: " + safeMessage(exception));
            }
        }).start();
    }

    @PermissionCallback
    private void storagePermissionCallbackBase64(PluginCall call) {
        if (getContext().checkSelfPermission(Manifest.permission.WRITE_EXTERNAL_STORAGE) == PackageManager.PERMISSION_GRANTED) {
            saveBase64(call);
            return;
        }

        call.reject("Izin penyimpanan diperlukan untuk menyimpan file di perangkat Android ini.");
    }

    private void downloadToDevice(PluginCall call, String rawUrl) {
        HttpURLConnection connection = null;

        try {
            URL url = new URL(rawUrl);
            connection = (HttpURLConnection) url.openConnection();
            connection.setConnectTimeout(CONNECT_TIMEOUT_MS);
            connection.setReadTimeout(READ_TIMEOUT_MS);
            connection.setInstanceFollowRedirects(true);
            connection.setRequestMethod("GET");

            String cookie = CookieManager.getInstance().getCookie(rawUrl);

            if (cookie != null && !cookie.isEmpty()) {
                connection.setRequestProperty("Cookie", cookie);
            }

            connection.setRequestProperty("Accept", "*/*");

            if (getBridge() != null && getBridge().getWebView() != null) {
                connection.setRequestProperty("User-Agent", getBridge().getWebView().getSettings().getUserAgentString());
            }

            int responseCode = connection.getResponseCode();

            if (responseCode < 200 || responseCode >= 300) {
                call.reject("Gagal mengunduh file (HTTP " + responseCode + ").");
                return;
            }

            String fileName = sanitizeFileName(call.getString("fileName"));
            String headerMime = connection.getContentType();
            String mimeType = resolveMimeType(call.getString("mimeType") != null ? call.getString("mimeType") : headerMime);
            String category = resolveCategory(call.getString("category"), mimeType);
            long contentLength = connection.getContentLengthLong();

            try (InputStream input = connection.getInputStream()) {
                saveStream(call, input, contentLength, fileName, mimeType, category, call.getString("album"));
            }
        } catch (Exception exception) {
            call.reject("Gagal mengunduh file: " + safeMessage(exception));
        } finally {
            if (connection != null) {
                connection.disconnect();
            }
        }
    }

    private void saveStream(
        PluginCall call,
        InputStream input,
        long contentLength,
        String fileName,
        String mimeType,
        String category,
        String album
    ) throws IOException {
        String safeAlbum = album != null && !album.trim().isEmpty() ? sanitizeFileName(album.trim()) : "Meet-Go";

        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
            saveWithMediaStore(call, input, fileName, mimeType, category, safeAlbum);
        } else {
            saveWithLegacyStorage(call, input, fileName, mimeType, category, safeAlbum);
        }
    }

    private void saveWithMediaStore(
        PluginCall call,
        InputStream input,
        String fileName,
        String mimeType,
        String category,
        String album
    ) throws IOException {
        Context context = getContext();
        ContentResolver resolver = context.getContentResolver();
        Uri collection;
        String directory;

        if ("image".equals(category)) {
            collection = MediaStore.Images.Media.getContentUri(MediaStore.VOLUME_EXTERNAL_PRIMARY);
            directory = Environment.DIRECTORY_PICTURES;
        } else if ("audio".equals(category)) {
            collection = MediaStore.Audio.Media.getContentUri(MediaStore.VOLUME_EXTERNAL_PRIMARY);
            directory = Environment.DIRECTORY_MUSIC;
        } else {
            collection = MediaStore.Downloads.getContentUri(MediaStore.VOLUME_EXTERNAL_PRIMARY);
            directory = Environment.DIRECTORY_DOWNLOADS;
        }

        ContentValues values = new ContentValues();
        values.put(MediaStore.MediaColumns.DISPLAY_NAME, fileName);
        values.put(MediaStore.MediaColumns.MIME_TYPE, mimeType);
        values.put(MediaStore.MediaColumns.RELATIVE_PATH, directory + File.separator + album);
        values.put(MediaStore.MediaColumns.IS_PENDING, 1);

        Uri uri = resolver.insert(collection, values);

        if (uri == null) {
            call.reject("MediaStore menolak membuat file baru.");
            return;
        }

        try {
            try (OutputStream output = resolver.openOutputStream(uri)) {
                if (output == null) {
                    throw new IOException("Tidak dapat membuka output MediaStore.");
                }

                copyStream(input, output);
            }

            ContentValues completed = new ContentValues();
            completed.put(MediaStore.MediaColumns.IS_PENDING, 0);
            resolver.update(uri, completed, null, null);

            JSObject result = new JSObject();
            result.put("uri", uri.toString());
            result.put("location", directory + "/" + album + "/" + fileName);
            result.put("displayName", fileName);
            result.put("mediaType", category);
            result.put("album", album);
            call.resolve(result);
        } catch (Exception exception) {
            resolver.delete(uri, null, null);
            throw exception instanceof IOException ? (IOException) exception : new IOException(exception);
        }
    }

    private void saveWithLegacyStorage(
        PluginCall call,
        InputStream input,
        String fileName,
        String mimeType,
        String category,
        String album
    ) throws IOException {
        File baseDirectory;

        if ("image".equals(category)) {
            baseDirectory = Environment.getExternalStoragePublicDirectory(Environment.DIRECTORY_PICTURES);
        } else if ("audio".equals(category)) {
            baseDirectory = Environment.getExternalStoragePublicDirectory(Environment.DIRECTORY_MUSIC);
        } else {
            baseDirectory = Environment.getExternalStoragePublicDirectory(Environment.DIRECTORY_DOWNLOADS);
        }

        File directory = new File(baseDirectory, album);

        if (!directory.exists() && !directory.mkdirs()) {
            throw new IOException("Tidak dapat membuat folder penyimpanan.");
        }

        File target = uniqueFile(directory, fileName);

        try (OutputStream output = new FileOutputStream(target)) {
            copyStream(input, output);
        }

        final Context context = getContext();
        MediaScannerConnection.scanFile(
            context,
            new String[] { target.getAbsolutePath() },
            new String[] { mimeType },
            null
        );

        JSObject result = new JSObject();
        result.put("path", target.getAbsolutePath());
        result.put("location", target.getAbsolutePath());
        result.put("displayName", target.getName());
        result.put("mediaType", category);
        result.put("album", album);
        call.resolve(result);
    }

    private File uniqueFile(File directory, String fileName) {
        File candidate = new File(directory, fileName);

        if (!candidate.exists()) {
            return candidate;
        }

        String name = fileName;
        String extension = "";
        int dot = fileName.lastIndexOf('.');

        if (dot > 0) {
            name = fileName.substring(0, dot);
            extension = fileName.substring(dot);
        }

        int counter = 1;

        while (candidate.exists()) {
            candidate = new File(directory, name + " (" + counter + ")" + extension);
            counter++;
        }

        return candidate;
    }

    private void copyStream(InputStream input, OutputStream output) throws IOException {
        byte[] buffer = new byte[8192];
        int read;

        while ((read = input.read(buffer)) != -1) {
            output.write(buffer, 0, read);
        }

        output.flush();
    }

    private String sanitizeFileName(String rawName) {
        String name = rawName == null ? "" : rawName.trim();
        name = name.replaceAll("[\\\\/:*?\"<>|\\p{Cntrl}]", "_");

        if (name.isEmpty() || ".".equals(name) || "..".equals(name)) {
            name = "lampiran";
        }

        return name.length() > 180 ? name.substring(0, 180) : name;
    }

    private String resolveMimeType(String rawMime) {
        String mime = rawMime == null ? "" : rawMime.trim().toLowerCase(Locale.ROOT);
        int semicolon = mime.indexOf(';');

        if (semicolon >= 0) {
            mime = mime.substring(0, semicolon).trim();
        }

        return mime.isEmpty() ? "application/octet-stream" : mime;
    }

    private String resolveCategory(String rawCategory, String mimeType) {
        String category = rawCategory == null ? "" : rawCategory.trim().toLowerCase(Locale.ROOT);

        if ("image".equals(category) || "audio".equals(category) || "download".equals(category)) {
            return category;
        }

        if (mimeType.startsWith("image/")) {
            return "image";
        }

        if (mimeType.startsWith("audio/")) {
            return "audio";
        }

        return "download";
    }

    private String safeMessage(Exception exception) {
        return exception.getMessage() != null ? exception.getMessage() : exception.getClass().getSimpleName();
    }
}
