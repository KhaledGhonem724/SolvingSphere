package org.teavm.classlib.java.lang;

import java.io.InputStream;
import org.teavm.interop.Import;

/** System.in of TeaVM is always empty. This one reads the input of the judge, and takes its place. */
public class TConsoleInputStream extends InputStream {
    @Import(module = "judge", name = "read") private static native int next();

    @Override public int read() { return next(); }

    @Override public int read(byte[] b, int from, int n) {
        if (n == 0) return 0;
        int i = 0;
        for (int c; i < n && (c = next()) >= 0; i++) b[from + i] = (byte) c;
        return i == 0 ? -1 : i;
    }
}
