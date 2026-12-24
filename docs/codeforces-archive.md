# The texts of Codeforces problems

Codeforces opens its pages only for people, so this site cannot read a problem there. Most of its problems up to February 2025
are in [open-r1/codeforces](https://huggingface.co/datasets/open-r1/codeforces), an open archive with the license CC BY 4.0.
The page of a problem names the archive, which the license asks for.

The texts are in `storage/app/private/codeforces.sqlite`, or where `CODEFORCES_ARCHIVE` says. The file is not in the repository.
Without it everything still works, and a problem of Codeforces comes only with the button in the browser.

## Making the file

The archive has 2.7 GB, but nearly all of it is tests. The texts are about 10 MB, and `hyparquet` (npm, MIT) can read only them.
In an empty folder outside this project run `npm install hyparquet@1.35.3`, and save this there as `fetch.mjs`:

```js
import { writeFileSync } from 'node:fs';
import { asyncBufferFromUrl, parquetReadObjects } from 'hyparquet';

const base = 'https://huggingface.co/datasets/open-r1/codeforces/resolve/main/data/';
const files = ['test-00000-of-00001', ...Array.from({ length: 11 }, (_, i) => `train-${String(i).padStart(5, '0')}-of-00011`)];
const columns = ['id', 'aliases', 'title', 'time_limit', 'memory_limit', 'description', 'input_format', 'output_format',
    'interaction_format', 'note', 'examples', 'input_mode', 'contest_start'];

const parts = await Promise.all(files.map(async (name) => {
    const rows = await parquetReadObjects({ file: await asyncBufferFromUrl({ url: `${base}${name}.parquet` }), columns });
    return rows.map((row) => JSON.stringify(row, (_, value) => (typeof value === 'bigint' ? Number(value) : value))).join('\n');
}));
writeFileSync('codeforces.jsonl', parts.join('\n') + '\n');
```

Then:

```
node fetch.mjs
php artisan app:import-codeforces path/to/codeforces.jsonl
php artisan app:fetch-statements
```

The last one gives their text to problems that were added here without it.

## What the archive does not have

- Pictures. The page of the problem says so.
- Small raised and lowered numbers in problems from before 2018: 10⁵ is written 105. `CodeforcesArchive::powers()` puts back the
  powers of ten that what is around them makes certain, and the page warns about the rest.
- A few problems whose text or formulas are missing. The command leaves them out, and says how many.
- Problems after February 2025. For these the button in the browser is still needed, one time for everybody.
