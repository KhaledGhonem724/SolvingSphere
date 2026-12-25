const NAMES = `
    algorithm any array bit bitset cassert cctype cerrno cfloat charconv chrono climits cmath compare complex concepts cstdarg cstddef
    cstdint cstdio cstdlib cstring ctime cwchar deque exception forward_list functional initializer_list iomanip ios iosfwd iostream
    istream iterator limits list map memory new numbers numeric optional ostream queue random ranges ratio regex set span sstream stack
    stdexcept streambuf string string_view system_error tuple type_traits typeinfo unordered_map unordered_set utility valarray variant
    vector
`
    .trim()
    .split(/\s+/);

/** bits/stdc++.h of GCC, which this compiler has not, with a function of GCC that many programs use. */
export const STANDARD_HEADER = `#pragma once
${NAMES.map((name) => `#include <${name}>`).join('\n')}
namespace std { template <class T> constexpr T __gcd(T a, T b) { while (b) { T c = a % b; a = b; b = c; } return a; } }
`;
