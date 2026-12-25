import java.io.ByteArrayOutputStream;
import java.io.File;
import java.net.URL;
import java.net.URLClassLoader;
import java.util.List;
import javax.tools.ToolProvider;
import org.teavm.diagnostics.DefaultProblemTextConsumer;
import org.teavm.tooling.TeaVMTargetType;
import org.teavm.tooling.TeaVMTool;
import org.teavm.vm.TeaVMOptimizationLevel;

/**
 * Compiles the Java files of a folder, then turns them into WebAssembly.
 * What is wrong with the code goes to stdout, with exit code 3.
 *
 * Arguments: the folder, then the names of the files in it. It writes classes/ and main.wasm in the same folder.
 */
public class JudgeBuild {
    public static void main(String[] args) throws Exception {
        File folder = new File(args[0]);
        File classes = new File(folder, "classes");
        classes.mkdir();

        // The code sees only the library of Java: nothing of TeaVM, which could reach JavaScript
        var command = new java.util.ArrayList<>(List.of("-proc:none", "-nowarn", "-g:none", "-encoding", "UTF-8", "--release", "21",
                "-cp", classes.getPath(), "-sourcepath", classes.getPath(), "-implicit:none", "-d", classes.getPath()));
        for (int i = 1; i < args.length; i++) command.add(new File(folder, args[i]).getPath());
        var said = new ByteArrayOutputStream();
        if (ToolProvider.getSystemJavaCompiler().run(null, null, said, command.toArray(new String[0])) != 0) {
            stop(said.toString().replace(folder.getPath() + File.separator, ""));
        }

        var tool = new TeaVMTool();
        tool.setClassLoader(new URLClassLoader(new URL[] {classes.toURI().toURL()}, JudgeBuild.class.getClassLoader()));
        tool.setTargetType(TeaVMTargetType.WEBASSEMBLY_GC);
        tool.setMainClass("JudgeLaunch");
        tool.setTargetDirectory(folder);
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
        if (!problems.isEmpty()) stop("This part of the Java library is not available here:\n" + problems);
        System.exit(0);
    }

    private static void stop(String why) {
        System.out.print(why);
        System.out.flush();
        System.exit(3);
    }
}
