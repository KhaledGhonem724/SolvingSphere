package org.teavm.classlib.java.util;

import java.io.IOException;
import java.io.InputStream;
import java.math.BigDecimal;
import java.math.BigInteger;
import java.util.InputMismatchException;
import java.util.NoSuchElementException;

/** java.util.Scanner for programs that read numbers, words and lines. TeaVM has none of its own. */
public final class TScanner implements java.util.Iterator<String>, java.io.Closeable {
    private final java.io.Reader in;
    private final StringBuilder text = new StringBuilder();
    private int at;
    private boolean ended;
    private final char[] block = new char[8192];

    public TScanner(InputStream in) { this(new java.io.InputStreamReader(in, java.nio.charset.StandardCharsets.UTF_8)); }
    public TScanner(java.io.Reader in) { this.in = in; }
    public TScanner(String text) { this(new java.io.StringReader(text)); }

    private boolean more() {
        if (ended) return false;
        try {
            if (at > 65536) { text.delete(0, at); at = 0; }
            int n = in.read(block, 0, block.length);
            if (n <= 0) { ended = true; return false; }
            text.append(block, 0, n);
            return true;
        } catch (IOException e) { ended = true; return false; }
    }
    private int peek(int ahead) {
        // "ahead" counts from "at", which more() may move
        while (at + ahead >= text.length()) if (!more()) return -1;
        return text.charAt(at + ahead);
    }
    /** The place and the end of the next word, from "at", or null */
    private int[] word() {
        int from = 0, c;
        while ((c = peek(from)) >= 0 && Character.isWhitespace(c)) from++;
        if (c < 0) return null;
        int to = from;
        while ((c = peek(to)) >= 0 && !Character.isWhitespace(c)) to++;
        return new int[] {from, to};
    }
    private String look() { int[] w = word(); return w == null ? null : text.substring(at + w[0], at + w[1]); }

    @Override public boolean hasNext() { return word() != null; }
    @Override public String next() {
        int[] w = word();
        if (w == null) throw new NoSuchElementException();
        String s = text.substring(at + w[0], at + w[1]);
        at += w[1];
        return s;
    }
    public boolean hasNextLine() { return peek(0) >= 0; }
    public String nextLine() {
        if (peek(0) < 0) throw new NoSuchElementException("No line found");
        int n = 0, c;
        while ((c = peek(n)) >= 0 && c != '\n' && c != '\r') n++;
        boolean two = c == '\r' && peek(n + 1) == '\n';
        String s = text.substring(at, at + n);
        at += n + (c < 0 ? 0 : two ? 2 : 1);
        return s;
    }
    private interface Parse<T> { T parse(String s); }
    private <T> T read(Parse<T> parse) {
        String s = look();
        if (s == null) throw new NoSuchElementException();
        try { T value = parse.parse(s); next(); return value; }
        catch (NumberFormatException e) { throw new InputMismatchException("For input string: \"" + s + "\""); }
    }
    private <T> boolean can(Parse<T> parse) {
        String s = look();
        if (s == null) return false;
        try { parse.parse(s); return true; } catch (NumberFormatException e) { return false; }
    }
    private static Boolean bool(String s) {
        if (s.equalsIgnoreCase("true")) return true;
        if (s.equalsIgnoreCase("false")) return false;
        throw new NumberFormatException();
    }
    public int nextInt() { return read(Integer::parseInt); }
    public long nextLong() { return read(Long::parseLong); }
    public double nextDouble() { return read(Double::parseDouble); }
    public float nextFloat() { return read(Float::parseFloat); }
    public short nextShort() { return read(Short::parseShort); }
    public byte nextByte() { return read(Byte::parseByte); }
    public boolean nextBoolean() { return read(TScanner::bool); }
    public BigInteger nextBigInteger() { return read(BigInteger::new); }
    public BigDecimal nextBigDecimal() { return read(BigDecimal::new); }
    public boolean hasNextInt() { return can(Integer::parseInt); }
    public boolean hasNextLong() { return can(Long::parseLong); }
    public boolean hasNextDouble() { return can(Double::parseDouble); }
    public boolean hasNextFloat() { return can(Float::parseFloat); }
    public boolean hasNextBoolean() { return can(TScanner::bool); }
    public boolean hasNextBigInteger() { return can(BigInteger::new); }
    @Override public void close() { }
}
