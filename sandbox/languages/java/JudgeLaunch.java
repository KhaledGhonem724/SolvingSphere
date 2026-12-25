import org.teavm.interop.Import;
import java.io.*;

/** Starts the program of the user with the input and the output of the judge. */
public class JudgeLaunch {
    @Import(module = "judge", name = "write") static native void write(int b);
    @Import(module = "judge", name = "fail") static native void fail(int c);
    @Import(module = "judge", name = "done") static native void done();

    public static void main(String[] args) {
        PrintStream out = new PrintStream(new OutputStream() {
            @Override public void write(int b) { JudgeLaunch.write(b & 255); }
            @Override public void write(byte[] b, int from, int n) { for (int i = 0; i < n; i++) JudgeLaunch.write(b[from + i] & 255); }
        }, false);
        System.setOut(out);
        System.setErr(new PrintStream(new OutputStream() { @Override public void write(int b) { } }));
        try {
            Main.main(new String[0]);
            out.flush();
        } catch (Throwable e) {
            out.flush();
            String s = e.toString();
            for (int i = 0; i < s.length() && i < 400; i++) fail(s.charAt(i));
        }
        done();
    }
}
