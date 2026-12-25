<?php

namespace Database\Seeders;

use App\Models\Problem;
use App\Services\ProblemWriter;
use Illuminate\Database\Seeder;

/** Two first problems of each kind that is written on this site. Safe to run again. */
class ProblemTypesSeeder extends Seeder
{
    public function run(ProblemWriter $writer): void
    {
        foreach ($this->problems() as $data) {
            if (Problem::where('website', Problem::OWN_SITE)->where('title', $data['title'])->doesntExist()) {
                $writer->save(new Problem, $data);
            }
        }
    }

    private function problems(): array
    {
        $shop = "CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT);\nCREATE TABLE orders (id INTEGER PRIMARY KEY, customer_id INTEGER, total INTEGER);";
        $input = fn (string ...$inputs) => array_map(fn ($text) => ['input' => $text], $inputs);

        return [
            [
                'type' => 'fix', 'title' => 'The highest temperature', 'difficulty' => 'easy', 'language' => 'python', 'tags' => ['Arrays'],
                'statement' => "The first line has the number of days. The second line has the temperature of each day.\n\nThe program should print the highest temperature, but on some inputs its answer is wrong. Find out when, and fix it.",
                'starter' => "n = int(input())\ntemps = list(map(int, input().split()))\n\nhighest = 0\nfor temp in temps:\n    if temp > highest:\n        highest = temp\n\nprint(highest)\n",
                'solution' => "input()\nprint(max(map(int, input().split())))\n",
                'samples' => $input("4\n21 30 25 28", "3\n-5 -2 -9"),
                'hidden' => $input("1\n-40", "1\n0", "5\n-1 -1 -1 -1 -1", "6\n3 7 7 2 -8 1"),
                'explanation' => 'The program started from `0`, so with only negative temperatures no day was higher. Start from the first value of the list instead: `highest = temps[0]`.',
            ],
            [
                'type' => 'fix', 'title' => 'Count the pages', 'difficulty' => 'medium', 'language' => 'javascript', 'tags' => ['Math'],
                'statement' => "A shop shows a fixed number of products on each page. Each line of the input has the number of products and the number shown on a page.\n\nPrint the number of pages for each line. This code is wrong in two ways.",
                'starter' => "const n = Number(readline());\nfor (let i = 0; i <= n; i++) {\n  const [products, size] = readline().split(' ').map(Number);\n  console.log(Math.floor(products / size) + 1);\n}\n",
                'solution' => "const n = Number(readline());\nfor (let i = 0; i < n; i++) {\n  const [products, size] = readline().split(' ').map(Number);\n  console.log(Math.ceil(products / size));\n}\n",
                'samples' => $input("2\n10 3\n9 3"),
                'hidden' => $input("1\n0 5", "3\n1 1\n1 100\n100 1", "2\n99 10\n101 10"),
                'explanation' => 'The loop ran one time too many (`<=`), and adding one after rounding down gives an empty page when the products fill the pages exactly. `Math.ceil` rounds up only when something is left.',
            ],
            [
                'type' => 'output', 'title' => 'One list or two?', 'difficulty' => 'easy', 'language' => 'python', 'tags' => ['Arrays'],
                'statement' => 'Read the code carefully, then write exactly what it prints.',
                'code' => "a = [1, 2, 3]\nb = a\nc = a[:]\nb.append(4)\nc.append(5)\nprint(len(a), len(b), len(c))\nprint(a[-1])\n",
                'explanation' => '`b = a` gives the same list a second name, so adding to `b` also changes `a`. `a[:]` makes a copy, so `c` is a list of its own.',
            ],
            [
                'type' => 'output', 'title' => 'Text and numbers', 'difficulty' => 'medium', 'language' => 'javascript', 'tags' => ['Strings'],
                'statement' => 'Read the code carefully, then write exactly what it prints.',
                'code' => "console.log('5' + 3);\nconsole.log('5' - 3);\nconsole.log([10, 9, 1].sort().join(' '));\n",
                'explanation' => 'With text on one side, `+` joins, but `-` always turns both sides into numbers. `sort()` without a function compares the values as text, so `10` comes before `9`.',
            ],
            [
                'type' => 'choice', 'title' => 'Searching a sorted list', 'difficulty' => 'easy', 'tags' => ['Binary Search'],
                'statement' => 'A sorted list has 1,000,000 numbers. About how many numbers does binary search look at, at most, to find one of them?',
                'options' => [['text' => '20', 'correct' => true], ['text' => '1,000', 'correct' => false], ['text' => '500,000', 'correct' => false], ['text' => '1,000,000', 'correct' => false]],
                'explanation' => 'Each step throws away half of the list. A million can be halved about 20 times before one number is left, because 2 to the power of 20 is a little more than a million.',
            ],
            [
                'type' => 'choice', 'title' => 'Fast ways to find a value', 'difficulty' => 'medium', 'tags' => ['Data Structures'],
                'statement' => 'You need to check many times whether a value is in a collection of a million values. In which of these is one check fast, without going through all the values?',
                'options' => [['text' => 'A hash set', 'correct' => true], ['text' => 'A balanced search tree', 'correct' => true], ['text' => 'A linked list', 'correct' => false], ['text' => 'An unsorted array', 'correct' => false]],
                'explanation' => 'A hash set goes almost straight to the value, and a balanced tree needs about 20 steps. The other two must look at the values one by one.',
            ],
            [
                'type' => 'sql', 'title' => 'Customers without orders', 'difficulty' => 'easy', 'tags' => ['SQL'],
                'statement' => 'Show the **name** of every customer who has never made an order.',
                'schema' => $shop, 'ordered' => false,
                'solution' => 'SELECT name FROM customers WHERE id NOT IN (SELECT customer_id FROM orders)',
                'samples' => $input("INSERT INTO customers VALUES (1, 'Salma'), (2, 'Omar'), (3, 'Nour');\nINSERT INTO orders VALUES (1, 1, 50), (2, 1, 20), (3, 3, 70);"),
                'hidden' => $input("INSERT INTO customers VALUES (1, 'Salma'), (2, 'Omar');", "INSERT INTO customers VALUES (1, 'Ali');\nINSERT INTO orders VALUES (1, 1, 10);", "INSERT INTO customers VALUES (5, 'Mona'), (6, 'Mona'), (7, 'Adam');\nINSERT INTO orders VALUES (1, 7, 10), (2, 7, 10);"),
                'explanation' => 'You can also use `LEFT JOIN orders` and keep the rows where `orders.id IS NULL`.',
            ],
            [
                'type' => 'sql', 'title' => 'Best customers', 'difficulty' => 'medium', 'tags' => ['SQL'],
                'statement' => 'Show the **name** of each customer and the **sum** of their orders, only for customers whose sum is 100 or more. Put the highest sum first, and customers with the same sum in the order of their names.',
                'schema' => $shop, 'ordered' => true,
                'solution' => "SELECT c.name, SUM(o.total) AS total\nFROM customers c JOIN orders o ON o.customer_id = c.id\nGROUP BY c.id\nHAVING SUM(o.total) >= 100\nORDER BY total DESC, c.name",
                'samples' => $input("INSERT INTO customers VALUES (1, 'Salma'), (2, 'Omar'), (3, 'Nour');\nINSERT INTO orders VALUES (1, 1, 60), (2, 1, 70), (3, 3, 200), (4, 2, 99);"),
                'hidden' => $input("INSERT INTO customers VALUES (1, 'Ziad'), (2, 'Adam');\nINSERT INTO orders VALUES (1, 1, 100), (2, 2, 100);", "INSERT INTO customers VALUES (1, 'Mona'), (2, 'Mona');\nINSERT INTO orders VALUES (1, 1, 80), (2, 2, 80), (3, 2, 30);", "INSERT INTO customers VALUES (1, 'Ali');"),
                'explanation' => '`WHERE` checks single rows before they are grouped. A condition on the sum belongs in `HAVING`, which runs after. Group by the id, because two customers can have the same name.',
            ],
        ];
    }
}
