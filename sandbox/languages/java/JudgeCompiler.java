import java.io.*;
import java.net.*;
import java.nio.charset.StandardCharsets;
import java.nio.file.*;
import java.util.*;
import java.util.jar.*;
import java.util.regex.Pattern;
import java.util.zip.*;
import org.teavm.diagnostics.DefaultProblemTextConsumer;
import org.teavm.model.PreOptimizingClassHolderSource;
import org.teavm.tooling.*;
import org.teavm.vm.TeaVMOptimizationLevel;

/**
 * Compiles Java programs to WebAssembly, one after the other, for as long as somebody asks. It runs none of them.
 *
 * Most of the work of one program was to look for files and to unpack the same ones again. Here they are in memory: only what
 * comes with the tools, which no program can change. Of the programs themselves nothing stays.
 *
 * stdin:  one line for each program: {"id": "...", "files": {"Main.java": "base64", ...}}
 * stdout: one line for each: the same id, with {"wasm": "base64"}, {"compile_error": "..."} or {"failed": "..."}
 *
 * Argument: the folder for its temporary files.
 *
 * Start it only through App\Services\Arena\JavaSandbox, which limits its memory and its time.
 */
public class JudgeCompiler {
    /** Minutes. Without work it ends, and is started again when there is some. */
    private static final int IDLE = 10;

    private static final String PREFIX = "solvingsphere-java-";

    private static final Pattern ID = Pattern.compile("\"id\":\"(\\w+)\"");
    private static final Pattern FILE = Pattern.compile("\"(\\w+\\.java)\":\"([A-Za-z0-9+/=]*)\"");

    /** The code is wrong. The message says why. */
    private static class Wrong extends Exception {
        /** The code was too much for the compiler, which may not be as it was before */
        final boolean isTooMuch;

        Wrong(String why, boolean isTooMuch) {
            super(why);
            this.isTooMuch = isTooMuch;
        }
    }

    private static volatile long lastWork = System.nanoTime();
    private static volatile boolean isBusy = false;

    public static void main(String[] args) throws Exception {
        // What the tools print is not an answer
        var answers = new PrintStream(new FileOutputStream(FileDescriptor.out), false, StandardCharsets.UTF_8);
        System.setOut(new PrintStream(OutputStream.nullOutputStream()));
        var questions = new BufferedReader(new InputStreamReader(System.in, StandardCharsets.UTF_8));
        endWhenIdle();
        var place = Path.of(args[0]);
        deleteOld(place);

        var tools = new Tools(JudgeCompiler.class.getClassLoader());
        for (String line; (line = questions.readLine()) != null; ) {
            isBusy = true;
            var id = ID.matcher(line);
            if (!id.find()) continue;
            var folder = Files.createTempDirectory(place, PREFIX);
            var isBroken = false;
            String answer;
            try {
                answer = "\"wasm\":\"" + Base64.getEncoder().encodeToString(compile(folder, line, tools)) + '"';
            } catch (Wrong e) {
                isBroken = e.isTooMuch;
                answer = "\"compile_error\":" + quote(e.getMessage().trim());
            } catch (Throwable e) {
                // What state it is in now is not known, so the next program gets a new process
                isBroken = true;
                answer = "\"failed\":" + quote(e.toString());
            } finally {
                delete(folder);
            }
            answers.print("{\"id\":\"" + id.group(1) + "\"," + answer + "}\n");
            answers.flush();
            if (isBroken) break;
            lastWork = System.nanoTime();
            isBusy = false;
        }
        System.exit(0);
    }

    private static byte[] compile(Path folder, String line, Tools tools) throws Exception {
        var classes = Files.createDirectory(folder.resolve("classes"));
        // The code sees only the library of Java: nothing of TeaVM, which could reach JavaScript
        var command = new ArrayList<>(List.of("-proc:none", "-nowarn", "-g:none", "-encoding", "UTF-8", "--release", "21",
                "-cp", classes.toString(), "-sourcepath", classes.toString(), "-implicit:none", "-d", classes.toString()));
        for (var file = FILE.matcher(line); file.find(); ) {
            var path = folder.resolve(file.group(1));
            Files.write(path, Base64.getDecoder().decode(file.group(2)));
            command.add(path.toString());
        }
        var said = new ByteArrayOutputStream();
        var code = javax.tools.ToolProvider.getSystemJavaCompiler().run(null, null, said, command.toArray(new String[0]));
        // 1 says that the code is wrong, and more that the compiler gave up
        if (code != 0) throw new Wrong(said.toString().replace(folder + File.separator, ""), code > 1);

        var tool = new TeaVMTool();
        var program = new Program(classes, tools);
        PreOptimizingClassHolderSource.isLibrary = name -> !program.isOwn(name);
        tool.setClassLoader(program);
        tool.setTargetType(TeaVMTargetType.WEBASSEMBLY_GC);
        tool.setMainClass("JudgeLaunch");
        tool.setTargetDirectory(folder.toFile());
        tool.setTargetFileName("main.wasm");
        tool.setObfuscated(true);
        tool.setStrict(true);
        // Threads take turns
        tool.setAsyncEnabled(true);
        tool.setOptimizationLevel(TeaVMOptimizationLevel.SIMPLE);
        tool.generate();

        var problems = new StringBuilder();
        for (var problem : tool.getProblemProvider().getSevereProblems()) {
            var text = new DefaultProblemTextConsumer();
            problem.render(text);
            problems.append(text.getText()).append('\n');
        }
        if (!problems.isEmpty()) throw new Wrong("This part of the Java library is not available here:\n" + problems, false);

        return Files.readAllBytes(folder.resolve("main.wasm"));
    }

    /** What comes with the tools, unpacked. A program cannot add to it. */
    private static class Tools {
        private static final String LOCALES = "org/teavm/classlib/impl/unicode/cldr-json.zip";

        final ClassLoader loader;
        private final Map<String, JarFile> jars = new HashMap<>();
        private final Map<String, byte[]> read = new HashMap<>();

        Tools(ClassLoader loader) throws IOException {
            this.loader = loader;
            for (var path : System.getProperty("java.class.path").split(File.pathSeparator)) {
                var jar = new JarFile(path);
                jar.stream().filter(entry -> !entry.isDirectory()).forEach(entry -> jars.putIfAbsent(entry.getName(), jar));
            }
            read.put(LOCALES, withoutUnused(load(LOCALES)));
        }

        boolean has(String name) {
            return jars.containsKey(name);
        }

        synchronized byte[] get(String name) throws IOException {
            if (!jars.containsKey(name)) return null;
            var data = read.get(name);
            if (data == null) read.put(name, data = load(name));
            return data;
        }

        private byte[] load(String name) throws IOException {
            try (var in = jars.get(name).getInputStream(jars.get(name).getEntry(name))) {
                return in.readAllBytes();
            }
        }

        /** The names and dates of all the languages on earth, of which only English is used. The others keep their names only. */
        private static byte[] withoutUnused(byte[] zip) throws IOException {
            var out = new ByteArrayOutputStream();
            try (var in = new ZipInputStream(new ByteArrayInputStream(zip)); var copy = new ZipOutputStream(out)) {
                for (ZipEntry entry; (entry = in.getNextEntry()) != null; ) {
                    var name = entry.getName();
                    var isUsed = name.matches("(.*/)?(supplemental|root|en|en[-_].*)/[^/]*");
                    var data = isUsed ? in.readAllBytes() : new byte[0];
                    var kept = new ZipEntry(name);
                    kept.setMethod(ZipEntry.STORED);
                    kept.setSize(data.length);
                    var sum = new CRC32();
                    sum.update(data);
                    kept.setCrc(sum.getValue());
                    copy.putNextEntry(kept);
                    copy.write(data);
                    copy.closeEntry();
                }
            }
            return out.toByteArray();
        }
    }

    /** The classes of one program, and before them those of the tools. */
    private static class Program extends ClassLoader {
        private final Map<String, byte[]> classes = new HashMap<>();
        private final Tools tools;

        Program(Path folder, Tools tools) throws IOException {
            super(tools.loader);
            this.tools = tools;
            try (var files = Files.walk(folder)) {
                for (var file : (Iterable<Path>) files.filter(Files::isRegularFile)::iterator) {
                    classes.put(folder.relativize(file).toString().replace(File.separatorChar, '/'), Files.readAllBytes(file));
                }
            }
        }

        /** Whether it is a class of the program, and not of the library. */
        boolean isOwn(String className) {
            var name = className.replace('.', '/') + ".class";
            return classes.containsKey(name) && !tools.has(name);
        }

        private byte[] bytes(String name) {
            try {
                // As every class loader asks its parent first
                var data = tools.get(name);
                return data != null ? data : classes.get(name);
            } catch (IOException e) {
                throw new UncheckedIOException(e);
            }
        }

        @Override
        public URL getResource(String name) {
            var data = bytes(name);
            return data == null ? getParent().getResource(name) : url(name, data);
        }

        @Override
        public Enumeration<URL> getResources(String name) throws IOException {
            var data = bytes(name);
            // Some files of the tools are in more than one of them
            return data == null || name.startsWith("META-INF/") ? getParent().getResources(name) : Collections.enumeration(List.of(url(name, data)));
        }

        @Override
        public InputStream getResourceAsStream(String name) {
            var data = bytes(name);
            return data == null ? getParent().getResourceAsStream(name) : new ByteArrayInputStream(data);
        }

        private static URL url(String name, byte[] data) {
            try {
                return URL.of(URI.create("memory:/" + URLEncoder.encode(name, StandardCharsets.UTF_8)), new URLStreamHandler() {
                    @Override
                    protected URLConnection openConnection(URL url) {
                        return new URLConnection(url) {
                            @Override
                            public void connect() {}

                            @Override
                            public InputStream getInputStream() {
                                return new ByteArrayInputStream(data);
                            }
                        };
                    }
                });
            } catch (MalformedURLException e) {
                throw new IllegalStateException(e);
            }
        }
    }

    private static void endWhenIdle() {
        var watch = new Thread(() -> {
            while (isBusy || System.nanoTime() - lastWork < IDLE * 60_000_000_000L) {
                try {
                    Thread.sleep(5000);
                } catch (InterruptedException e) {
                    return;
                }
            }
            System.exit(0);
        });
        watch.setDaemon(true);
        watch.start();
    }

    /** What is left of a compiler that was stopped in the middle of its work. */
    private static void deleteOld(Path place) {
        var left = place.toFile().listFiles((folder, name) -> name.startsWith(PREFIX));
        for (var folder : left == null ? new File[0] : left) {
            if (folder.lastModified() < System.currentTimeMillis() - 3_600_000) delete(folder.toPath());
        }
    }

    private static void delete(Path folder) {
        try (var all = Files.walk(folder)) {
            all.sorted(Comparator.reverseOrder()).forEach(path -> path.toFile().delete());
        } catch (IOException e) {
            // The folder for temporary files is cleaned by others too
        }
    }

    private static String quote(String text) {
        var out = new StringBuilder("\"");
        text.chars().limit(4000).forEach(c -> {
            if (c == '"' || c == '\\') out.append('\\').append((char) c);
            else if (c < 32 || c > 126) out.append(String.format("\\u%04x", c));
            else out.append((char) c);
        });
        return out.append('"').toString();
    }
}
