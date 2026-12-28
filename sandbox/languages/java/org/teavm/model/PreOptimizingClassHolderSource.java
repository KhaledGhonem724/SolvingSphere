package org.teavm.model;

import java.util.HashMap;
import java.util.LinkedHashMap;
import java.util.Map;
import java.util.function.Predicate;
import org.teavm.model.optimization.GlobalValueNumbering;
import org.teavm.model.optimization.UnusedVariableElimination;
import org.teavm.model.transformation.NoSuchFieldCatchElimination;

/**
 * As in TeaVM, but it reads each class of the library only once for all the programs that JudgeCompiler compiles. TeaVM makes a
 * copy of a class before it changes anything in it (DependencyClassSource), so a program leaves nothing in the ones that are here.
 */
public class PreOptimizingClassHolderSource implements ClassHolderSource {
    /** Which classes are the same for every program. None, unless somebody says so. */
    public static volatile Predicate<String> isLibrary = name -> false;

    private static final Map<String, ClassHolder> LIBRARY = new HashMap<>();

    private final ClassHolderSource inner;
    private final Map<String, ClassHolder> cache = new LinkedHashMap<>();

    public PreOptimizingClassHolderSource(ClassHolderSource inner) {
        this.inner = inner;
    }

    @Override
    public ClassHolder get(String name) {
        var result = cache.get(name);
        if (result == null) {
            var isShared = isLibrary.test(name);
            result = isShared ? LIBRARY.get(name) : null;
            if (result == null) {
                result = optimize(inner, name);
                if (result == null) return null;
                if (isShared) LIBRARY.put(name, result);
            }
            cache.put(name, result);
        }
        return result;
    }

    public static ClassHolder optimize(ClassHolderSource source, String name) {
        var result = source.get(name);
        if (result == null) return null;
        var elimination = new NoSuchFieldCatchElimination();
        for (var method : result.getMethods()) {
            if (method.getProgram() == null) continue;
            elimination.apply(method.getProgram(), method.parameterCount());
            new GlobalValueNumbering(true).optimize(method.getProgram());
            new UnusedVariableElimination().optimize(method, method.getProgram());
        }
        return result;
    }
}
