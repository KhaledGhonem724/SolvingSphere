// What the C++ library of this toolchain has not: operator new that throws
#include <cstdlib>
#include <new>
static void* get(std::size_t n) { if (void* p = std::malloc(n ? n : 1)) return p; throw std::bad_alloc(); }
static void* get(std::size_t n, std::align_val_t a) { std::size_t k = (std::size_t) a; if (k < sizeof(void*)) k = sizeof(void*); if (void* p = std::aligned_alloc(k, (n + k) / k * k)) return p; throw std::bad_alloc(); }
void* operator new(std::size_t n) { return get(n); }
void* operator new[](std::size_t n) { return get(n); }
void* operator new(std::size_t n, const std::nothrow_t&) noexcept { return std::malloc(n ? n : 1); }
void* operator new[](std::size_t n, const std::nothrow_t&) noexcept { return std::malloc(n ? n : 1); }
void* operator new(std::size_t n, std::align_val_t a) { return get(n, a); }
void* operator new[](std::size_t n, std::align_val_t a) { return get(n, a); }
void operator delete(void* p) noexcept { std::free(p); }
void operator delete[](void* p) noexcept { std::free(p); }
void operator delete(void* p, std::size_t) noexcept { std::free(p); }
void operator delete[](void* p, std::size_t) noexcept { std::free(p); }
void operator delete(void* p, const std::nothrow_t&) noexcept { std::free(p); }
void operator delete[](void* p, const std::nothrow_t&) noexcept { std::free(p); }
void operator delete(void* p, std::align_val_t) noexcept { std::free(p); }
void operator delete[](void* p, std::align_val_t) noexcept { std::free(p); }
void operator delete(void* p, std::size_t, std::align_val_t) noexcept { std::free(p); }
void operator delete[](void* p, std::size_t, std::align_val_t) noexcept { std::free(p); }

// Around main, so that an exception that nobody catches says what it is
#include <cstdio>
#include <exception>
extern "C" int __real___main_void();
extern "C" int __wrap___main_void() {
    try {
        return __real___main_void();
    } catch (const std::exception& e) {
        std::fprintf(stderr, "Uncaught exception: %s\n", e.what());
    } catch (...) {
        std::fputs("Uncaught exception\n", stderr);
    }
    std::fflush(stdout);
    std::_Exit(134);
}
