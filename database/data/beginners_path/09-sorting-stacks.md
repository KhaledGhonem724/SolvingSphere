في هذه المحطة أداتان: الترتيب، وهو يكشف أشياء لا تظهر في القيم المبعثرة، والـ Stack، وهو يتذكر آخر شيء حدث.

## الترتيب حسب ما تريد

كل لغة فيها ترتيب جاهز وسريع، فلا تكتبه بنفسك. المهم أن تعرف كيف تخبره **بماذا** يقارن. هذا برنامج يرتب الكلمات من الأقصر إلى الأطول، والمتساوية في الطول حسب الحروف:

```python
words = input().split()
words.sort(key=lambda w: (len(w), w))
print(*words)
```

```cpp
#include <algorithm>
#include <iostream>
#include <string>
#include <vector>
using namespace std;

int main() {
    vector<string> words;
    string w;
    while (cin >> w) words.push_back(w);

    sort(words.begin(), words.end(), [](const string &a, const string &b) {
        if (a.size() != b.size()) return a.size() < b.size();
        return a < b;
    });

    for (size_t i = 0; i < words.size(); i++) {
        cout << (i ? " " : "") << words[i];
    }
    cout << "\n";
}
```

المدخل:

```input
banana fig apple kiwi date
```

الناتج:

```output
fig date kiwi apple banana
```

والنص أيضًا يمكن ترتيب حروفه. فكّر: ماذا يحدث لكلمتين فيهما الحروف نفسها عندما ترتب حروف كل واحدة؟

## الـ Stack: آخر ما دخل أول ما يخرج

تخيّل أطباقًا فوق بعضها. تضع الطبق فوق، وتأخذ من فوق. هذه العمليات الثلاث هي كل شيء:

| العملية | Python | `C++` |
| --- | --- | --- |
| ضع فوق | `st.append(x)` | `st.push(x)` |
| خذ من فوق | `st.pop()` | `st.top()` ثم `st.pop()` |
| هل هو فارغ؟ | `not st` | `st.empty()` |

استخدمه عندما يكون الشيء الجديد مرتبطًا **بآخر** شيء لم ينتهِ بعد. هذا برنامج يحذف كل حرفين متجاورين متشابهين، ويكرر ذلك حتى لا يبقى منهما شيء:

```python
st = []
for c in input():
    if st and st[-1] == c:
        st.pop()
    else:
        st.append(c)
print(''.join(st))
```

```cpp
#include <iostream>
#include <string>
using namespace std;

int main() {
    string s, st;
    cin >> s;

    for (char c : s) {
        if (!st.empty() && st.back() == c) st.pop_back();
        else st.push_back(c);
    }
    cout << st << "\n";
}
```

المدخل:

```input
cabbad
```

الناتج:

```output
cd
```

امشِ معه: `c` ثم `ca` ثم `cab`. تأتي `b` الثانية فتحذف الأولى ويبقى `ca`، ثم تأتي `a` فتحذف `a` ويبقى `c`، ثم `cd`. مرة واحدة على النص كفت.

وفي `C++` استخدمنا `string` كأنه Stack، لأن الإضافة والحذف من آخره سريعان.

## أخطاء شائعة

- الأخذ من Stack فارغ يوقف البرنامج. افحصه أولًا.
- نسيان ما تبقى في الـ Stack بعد نهاية الحلقة. أحيانًا بقاؤه يعني أن الإجابة خطأ.
- في Python، `a.sort()` ترتب القائمة نفسها ولا تعيد شيئًا، بينما `sorted(a)` تعيد قائمة جديدة.

## قبل المسائل

في مسألة الأقواس اسأل: عندما أرى قوسًا يُغلق، أي قوس مفتوح يجب أن يكون شريكه؟ الأول أم الأخير؟
