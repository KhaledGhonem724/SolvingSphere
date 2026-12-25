القائمة تحفظ قيمًا كثيرة تحت اسم واحد. وكل قيمة لها رقم مكان يبدأ من **صفر**: أول قيمة هي `a[0]`، وآخر قيمة هي `a[n - 1]`.

## قراءة الأعداد والمرور عليها

الشكل المشهور في المسائل: سطر فيه عدد القيم، وبعده سطر فيه القيم نفسها. هذا برنامج يعدّ كم قيمة أكبر من المتوسط:

```python
n = int(input())
a = list(map(int, input().split()))

average = sum(a) / n
count = 0
for x in a:
    if x > average:
        count += 1
print(count)
```

```cpp
#include <iostream>
#include <vector>
using namespace std;

int main() {
    int n;
    cin >> n;
    vector<int> a(n);
    double sum = 0;
    for (int &x : a) {
        cin >> x;
        sum += x;
    }

    int count = 0;
    for (int x : a) {
        if (x > sum / n) count++;
    }
    cout << count << "\n";
}
```

المدخل:

```input
5
2 4 6 8 100
```

الناتج:

```output
1
```

## عندما لا تعرف عدد القيم

بعض المسائل لا تخبرك بعدد القيم، وقد يكون السطر فارغًا. اقرأ المدخل كله مرة واحدة:

```python
import sys

data = sys.stdin.read().split()
first = int(data[0])
rest = [int(x) for x in data[1:]]
print(first, len(rest), rest)
```

المدخل:

```input
7
10 20 30
```

الناتج:

```output
7 3 [10, 20, 30]
```

وفي `C++` استمر في القراءة ما دام هناك أعداد: `while (cin >> x)`.

## الشبكة: قائمة من القوائم

الشبكة قائمة، وكل عنصر فيها صف كامل. القيمة في الصف `r` والعمود `c` هي `grid[r][c]`. هذا برنامج يطبع مجموع كل صف، ثم مجموع كل عمود:

```python
import sys

grid = [list(map(int, line.split())) for line in sys.stdin if line.strip()]

for row in grid:
    print('row', sum(row))
for c in range(len(grid[0])):
    print('column', sum(row[c] for row in grid))
```

```cpp
#include <iostream>
#include <sstream>
#include <string>
#include <vector>
using namespace std;

int main() {
    vector<vector<int>> grid;
    string line;
    while (getline(cin, line)) {
        stringstream in(line);
        vector<int> row;
        int x;
        while (in >> x) row.push_back(x);
        if (!row.empty()) grid.push_back(row);
    }

    for (auto &row : grid) {
        int sum = 0;
        for (int x : row) sum += x;
        cout << "row " << sum << "\n";
    }
    for (size_t c = 0; c < grid[0].size(); c++) {
        int sum = 0;
        for (auto &row : grid) sum += row[c];
        cout << "column " << sum << "\n";
    }
}
```

المدخل:

```input
1 2 3
4 5 6
```

الناتج:

```output
row 6
row 15
column 5
column 7
column 9
```

## أخطاء شائعة

- المكان `a[n]` غير موجود. آخر مكان هو `n - 1`.
- لا تبدأ البحث عن الأكبر أو الأصغر بقيمة من عندك. فكّر: ماذا لو كانت كل القيم سالبة؟
- في Python، السطر `b = a` لا ينسخ القائمة، بل يعطيها اسمًا ثانيًا. للنسخ اكتب `b = a[:]`.

## قبل المسائل

في هذه المحطة شكلان جديدان من المسائل: كود فيه خطأ عليك أن تجده، وكود عليك أن تتوقع ناتجه. في الاثنين امشِ مع الكود سطرًا بسطر على ورقة، واكتب قيمة كل متغير بعد كل سطر.
