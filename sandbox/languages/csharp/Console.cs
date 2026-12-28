// System.Console for the judge. The one of .NET can not read any input inside WebAssembly.
using System.IO;
using System.Text;

[assembly: System.Reflection.AssemblyVersion("9.0.0.0")]

namespace System
{
    public enum ConsoleColor { Black, DarkBlue, DarkGreen, DarkCyan, DarkRed, DarkMagenta, DarkYellow, Gray, DarkGray, Blue, Green, Cyan, Red, Magenta, Yellow, White }

    public delegate void ConsoleCancelEventHandler(object sender, ConsoleCancelEventArgs e);
    public sealed class ConsoleCancelEventArgs : EventArgs { internal ConsoleCancelEventArgs() { } public bool Cancel { get; set; } }

    /// <summary>Stops a program that prints without end.</summary>
    internal sealed class Output : Stream
    {
        private const int Most = 5 * 1024 * 1024;
        private static int _size;
        private readonly FileStream _file = new("/output", FileMode.Append, FileAccess.Write, FileShare.ReadWrite, 0);

        internal static void Restart() => _size = 0;
        public override void Write(ReadOnlySpan<byte> data)
        {
            if ((_size += data.Length) > Most) throw new IOException("too much output");
            _file.Write(data);
        }
        public override void Write(byte[] data, int from, int count) => Write(data.AsSpan(from, count));
        public override void Flush() => _file.Flush();
        protected override void Dispose(bool disposing) => _file.Dispose();
        public override bool CanRead => false;
        public override bool CanSeek => false;
        public override bool CanWrite => true;
        public override long Length => throw new NotSupportedException();
        public override long Position { get => throw new NotSupportedException(); set => throw new NotSupportedException(); }
        public override int Read(byte[] data, int from, int count) => throw new NotSupportedException();
        public override long Seek(long to, SeekOrigin origin) => throw new NotSupportedException();
        public override void SetLength(long value) => throw new NotSupportedException();
    }

    public static class Console
    {
        private static readonly Encoding Utf8 = new UTF8Encoding(false);
        private static TextReader _in;
        private static TextWriter _out, _error;

        public static Stream OpenStandardInput() => new FileStream("/input", FileMode.Open, FileAccess.Read, FileShare.ReadWrite, 65536);
        public static Stream OpenStandardInput(int bufferSize) => OpenStandardInput();
        public static Stream OpenStandardOutput() => new Output();
        public static Stream OpenStandardOutput(int bufferSize) => OpenStandardOutput();
        public static Stream OpenStandardError() => Stream.Null;
        public static Stream OpenStandardError(int bufferSize) => Stream.Null;

        public static TextReader In => _in ??= new StreamReader(OpenStandardInput(), Utf8, false, 65536);
        public static TextWriter Out => _out ??= new StreamWriter(OpenStandardOutput(), Utf8, 65536);
        public static TextWriter Error => _error ??= TextWriter.Null;
        public static void SetIn(TextReader newIn) => _in = newIn ?? throw new ArgumentNullException(nameof(newIn));
        public static void SetOut(TextWriter newOut) { _out?.Flush(); _out = newOut ?? throw new ArgumentNullException(nameof(newOut)); }
        public static void SetError(TextWriter newError) => _error = newError ?? throw new ArgumentNullException(nameof(newError));

        private static void Restart()
        {
            (_in, _out, _error) = (null, null, null);
            Output.Restart();
        }

        public static Encoding InputEncoding { get => Utf8; set { } }
        public static Encoding OutputEncoding { get => Utf8; set { } }
        public static bool IsInputRedirected => true;
        public static bool IsOutputRedirected => true;
        public static bool IsErrorRedirected => true;
        public static ConsoleColor ForegroundColor { get; set; } = ConsoleColor.Gray;
        public static ConsoleColor BackgroundColor { get; set; }
        public static string Title { get => ""; set { } }
        public static void ResetColor() { }
        public static void Clear() { }
        public static event ConsoleCancelEventHandler CancelKeyPress { add { } remove { } }

        public static int Read() => In.Read();
        public static string ReadLine() => In.ReadLine();

        public static void WriteLine() => Out.WriteLine();
        public static void WriteLine(bool value) => Out.WriteLine(value);
        public static void WriteLine(char value) => Out.WriteLine(value);
        public static void WriteLine(char[] buffer) => Out.WriteLine(buffer);
        public static void WriteLine(char[] buffer, int index, int count) => Out.WriteLine(buffer, index, count);
        public static void WriteLine(decimal value) => Out.WriteLine(value);
        public static void WriteLine(double value) => Out.WriteLine(value);
        public static void WriteLine(float value) => Out.WriteLine(value);
        public static void WriteLine(int value) => Out.WriteLine(value);
        public static void WriteLine(uint value) => Out.WriteLine(value);
        public static void WriteLine(long value) => Out.WriteLine(value);
        public static void WriteLine(ulong value) => Out.WriteLine(value);
        public static void WriteLine(object value) => Out.WriteLine(value);
        public static void WriteLine(string value) => Out.WriteLine(value);
        public static void WriteLine(ReadOnlySpan<char> value) => Out.WriteLine(value);
        public static void WriteLine(string format, object arg0) => Out.WriteLine(format, arg0);
        public static void WriteLine(string format, object arg0, object arg1) => Out.WriteLine(format, arg0, arg1);
        public static void WriteLine(string format, object arg0, object arg1, object arg2) => Out.WriteLine(format, arg0, arg1, arg2);
        public static void WriteLine(string format, params object[] arg) => Out.WriteLine(format, arg ?? new object[] { null });
        public static void WriteLine(string format, params ReadOnlySpan<object> arg) => Out.WriteLine(format, arg);
        public static void Write(bool value) => Out.Write(value);
        public static void Write(char value) => Out.Write(value);
        public static void Write(char[] buffer) => Out.Write(buffer);
        public static void Write(char[] buffer, int index, int count) => Out.Write(buffer, index, count);
        public static void Write(decimal value) => Out.Write(value);
        public static void Write(double value) => Out.Write(value);
        public static void Write(float value) => Out.Write(value);
        public static void Write(int value) => Out.Write(value);
        public static void Write(uint value) => Out.Write(value);
        public static void Write(long value) => Out.Write(value);
        public static void Write(ulong value) => Out.Write(value);
        public static void Write(object value) => Out.Write(value);
        public static void Write(string value) => Out.Write(value);
        public static void Write(ReadOnlySpan<char> value) => Out.Write(value);
        public static void Write(string format, object arg0) => Out.Write(format, arg0);
        public static void Write(string format, object arg0, object arg1) => Out.Write(format, arg0, arg1);
        public static void Write(string format, object arg0, object arg1, object arg2) => Out.Write(format, arg0, arg1, arg2);
        public static void Write(string format, params object[] arg) => Out.Write(format, arg ?? new object[] { null });
        public static void Write(string format, params ReadOnlySpan<object> arg) => Out.Write(format, arg);
    }
}
