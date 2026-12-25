أسئلة مثل «كم مرة ظهر؟» و«هل رأيته من قبل؟» تتكرر في كل مكان. ولها أداتان سريعتان جدًا، مهما كان عدد القيم.

## المجموعة: هل رأيته من قبل؟

المجموعة `set` تحفظ القيم **بدون تكرار**، وتجيب فورًا عن سؤال: هل هذه القيمة موجودة؟ هذا برنامج يجد أول عدد يتكرر:

```python
seen = set()
answer = 'none'
for x in input().split():
    if x in seen:
        answer = x
        break
    seen.add(x)
print(answer)
```

```cpp
#include <iostream>
#include <set>
#include <string>
using namespace std;

int main() {
    set<string> seen;
    string x, answer = "none";
    while (cin >> x) {
        if (seen.count(x)) {
            answer = x;
            break;
        }
        seen.insert(x);
    }
    cout << answer << "\n";
}
```

المدخل:

```input
4 8 15 8 4
```

الناتج:

```output
8
```

## القاموس: قيمة لكل مفتاح

القاموس `dict` (وفي `C++` اسمه `map`) يربط كل **مفتاح** بقيمة. ومن أشهر استخداماته أن يكون المفتاح هو الشيء، والقيمة هي عدد مرات ظهوره. هذا برنامج يعدّ الأصوات:

```python
votes = {}
for name in input().split():
    votes[name] = votes.get(name, 0) + 1

for name in sorted(votes):
    print(name, votes[name])
```

```cpp
#include <iostream>
#include <map>
#include <string>
using namespace std;

int main() {
    map<string, int> votes;
    string name;
    while (cin >> name) votes[name]++;

    for (auto &[key, count] : votes) {
        cout << key << " " << count << "\n";
    }
}
```

المدخل:

```input
mona ali mona sara ali mona
```

الناتج:

```output
ali 2
mona 3
sara 1
```

التعبير `votes.get(name, 0)` يعني: أعطني العدد الموجود، أو صفرًا لو كان الاسم جديدًا. وفي `C++` يبدأ العدد من صفر وحده، والمفاتيح تكون مرتبة دائمًا.

ويصلح القاموس أيضًا كجدول تكتبه بنفسك، مثل سعر كل صنف: `price = {'tea': 5, 'coffee': 12}`.

## لماذا لا نبحث في قائمة؟

البحث في قائمة يمر على القيم واحدة واحدة. فلو كانت القائمة فيها 100,000 قيمة وبحثت فيها 100,000 مرة، فهذه 10 مليارات خطوة. أما المجموعة والقاموس فيصلان إلى القيمة في خطوة واحدة تقريبًا.

## أخطاء شائعة

- `votes[name]` في Python تعطي خطأ لو كان المفتاح غير موجود. استخدم `get`، أو افحص بـ `in` أولًا.
- الحرفان `A` و`a` مفتاحان مختلفان. حوّل النص كله إلى حروف صغيرة لو كانت المسألة لا تفرّق بينهما.
- لا تعتمد على ترتيب القيم داخل `set`. رتّبها قبل الطباعة.

## قبل المسائل

حدد أولًا: هل يكفي أن أعرف أن الشيء **موجود**، فأستخدم مجموعة، أم أحتاج **عدده أو قيمته**، فأستخدم قاموسًا؟
