// Starts the program of the user, and keeps what it printed and why it stopped.
using System;
using System.IO;
using System.Linq;
using System.Reflection;
using System.Runtime.Loader;
using System.Threading.Tasks;

static class JudgeLaunch
{
    static bool ended;

    static async Task<int> Main()
    {
        int code = 0;
        // A program that ended itself left its own behind
        typeof(Console).GetMethod("Restart", BindingFlags.Static | BindingFlags.NonPublic).Invoke(null, null);
        // .NET tells this only the first time that a program ends itself with Environment.Exit
        if (ended) ((StreamWriter)Console.Out).AutoFlush = true;
        AppDomain.CurrentDomain.ProcessExit += (_, _) =>
        {
            ended = true;
            Flush();
        };
        try
        {
            // Loaded again for each test, so its static fields start over
            var main = new AssemblyLoadContext(null).LoadFromStream(new MemoryStream(File.ReadAllBytes("/program"))).EntryPoint;
            // The compiler hides an async Main behind one that waits for it, and nothing can wait here
            const BindingFlags any = BindingFlags.Static | BindingFlags.Public | BindingFlags.NonPublic;
            if (main.Name.StartsWith('<'))
                main = main.DeclaringType.GetMethods(any).FirstOrDefault(m => m.Name is "Main" or "<Main>$" && typeof(Task).IsAssignableFrom(m.ReturnType)) ?? main;
            object result = main.Invoke(null, BindingFlags.DoNotWrapExceptions, null, main.GetParameters().Length == 0 ? null : new object[] { Array.Empty<string>() }, null);
            if (result is Task task)
            {
                await task;
                result = (task as Task<int>)?.Result;
            }
            if (result is int number) code = number;
        }
        catch (Exception e)
        {
            string text = e.GetType().Name + ": " + e.Message;
            File.WriteAllText("/error", text.Length > 400 ? text.Substring(0, 400) : text);
        }
        Flush();
        return code;
    }

    static void Flush()
    {
        try { Console.Out.Flush(); }
        catch (Exception e) { File.WriteAllText("/error", "Error: " + e.Message); }
    }
}
