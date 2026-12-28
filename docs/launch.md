# Putting the site in front of real people

Do the steps in this order. The first part moves the site that runs now to this version, on the same computer. The second part is for a server that others can reach.

## 1. Move the running site to this version

Practiced on a copy of the real data; the results are at the end of this page.

1. **Stop everything** that uses the site: the server, the queue workers, `npm run dev`.
2. **Make a copy of the database.** This works from the old version too, and takes also what is still in the `-wal` file (a plain copy of `database.sqlite` does not):

   ```
   php -r "(new PDO('sqlite:database/database.sqlite'))->exec(\"VACUUM INTO 'before-launch.sqlite'\");"
   ```

   Look that `before-launch.sqlite` is there and about as large as the old file. Then keep it in another folder too.
3. **Bring the code**: merge the branch, then `composer install` and `npm ci`, then `npm run build`.
4. **Update the database**: `php artisan migrate`. It only adds tables and columns.
5. **Clear what was remembered**: `php artisan optimize:clear`.
6. **Start again**, and open: the home page, a problem, `/communities`, and a community you own.

**To go back:** stop everything, return to the old version of the code, delete `database.sqlite`, `database.sqlite-wal` and `database.sqlite-shm`, and put `before-launch.sqlite` in the place of `database.sqlite`. What people did after the copy is lost, so decide early.

## 2. From SQLite to MySQL

SQLite lets one person write at a time. Do this before the first real contest.

1. Turn on `extension=pdo_mysql` in `php.ini`.
2. Make an empty database (`utf8mb4`) and a user who can use only this database.
3. Stop the site. Fill the `DB_…` lines in `.env`, with `DB_CONNECTION=mysql`.
4. `php artisan migrate`, then `php artisan app:copy-from-sqlite database/database.sqlite`. Both must be on the same version. The command refuses when the new database has people in it, and compares the number of rows at the end.
5. Start the site. Keep the SQLite file until you are sure.

## 3. A server for others

### Settings in `.env`

| Line | Value | Why |
| --- | --- | --- |
| `APP_NAME` | `SolvingSphere` | It is in the title of every page and in the mails |
| `APP_ENV` | `production` | |
| `APP_DEBUG` | `false` | With `true`, a mistake shows the code and the settings to everybody |
| `APP_URL` | `https://…` | The links in mails start with it |
| `SESSION_SECURE_COOKIE` | `true` | The login is never sent without https |
| `TRUSTED_PROXIES` | the address of the server in front, such as `127.0.0.1` | Without it everybody seems to come from one address, and the limits for one person stop all of them |
| `MAIL_…` | a real mail service | With `log` nobody gets the link for a new password |
| `LOG_STACK` | `daily` | One file for each day |

Then `php artisan optimize`, and again after every change of `.env` or of the code. Never run the tests while it is on: they would use the real database. `php artisan optimize:clear` turns it off.

### What must always run

| What | How | Without it |
| --- | --- | --- |
| The site | nginx or Apache with PHP-FPM, with `public/` as its folder. **Not** `php artisan serve` | |
| Queue workers | `php artisan queue:work --sleep=0.3 --tries=2`, twice or more (see [contests.md](contests.md)) | No solution is judged |
| The clock | `php artisan schedule:run` every minute (cron or the Windows Task Scheduler) | No backup, and the final of a championship fills only when somebody opens a page of the contests |
| The live server | `php artisan reverb:start`, only with `BROADCAST_CONNECTION=reverb` | Chats refresh every few seconds instead |

After new code: `php artisan queue:restart`. The workers keep the old code until then.

The judge runs the code of strangers. Keep it on a computer that has nothing else of value, with a user who has few rights. The HackerEarth service (`hackerearth_scraper.py`) listens only on this computer. Leave it like this.

### The first admin

Make an account on the site, then `php artisan app:make-admin <user_handle>`.

### The roadmap for beginners

`php artisan app:beginners-path <user_handle>` gives this user the ready roadmap (10 stations, 38 problems that are judged here) as a private draft. It needs the problems of `ExercismSeeder` and `ProblemTypesSeeder`. A coach can review it with its private link. To open it to everybody, change who sees it on its page.

The text is in `database/data/beginners_path`. Every program there has its input and output under it, and the tests run it. Changing the files does not change a draft that was made before.

Those with the authority `manage_containers` (Super Admin and Coach) see the button "Recommend" on public sheets, topics and roadmaps. What they recommend comes first in the lists. Making it private takes the mark away.

## 4. Backups

`php artisan app:backup` writes the whole database to `storage/app/backups` while people use the site. The clock runs it at 04:00 (Cairo). The last 14 files stay. On MySQL it uses `mysqldump`; when that is not in PATH, give the full path in `MYSQLDUMP=` in `.env`.

- **Copy the files to another computer.** A backup beside the database is lost together with it. The files hold addresses and passwords (hashed), so keep them private.
- Pictures and other files are in `storage/app/private` and `storage/app/public`. Copy these too.
- To restore on MySQL: `mysql -u … -p <new empty database> < file.sql`, then change `DB_DATABASE`. On SQLite: as in "To go back".
- Try a restore once before the first contest.

## 5. The week with real people

One coach and 5 to 15 students, one week. It is done when all of this happened and nobody needed help:

- [ ] The coach made the community public, and wrote its page.
- [ ] Students asked to join from the public page, and the coach accepted them.
- [ ] A training with one level and two weeks; the students solved the first week.
- [ ] The coach marked the attendance of one session, and saw who is behind.
- [ ] Teams were made, and a contest of an hour with a freeze and results on the projector.
- [ ] One student asked for a new password and got the mail.
- [ ] One student did all of it on a phone.
- [ ] A backup was made, copied to another computer and restored there.

Every day look at `storage/logs`, and at `php artisan queue:failed`.

## The practice run

On 25 December 2026, with a copy of the data of the running site (24,182 rows, 6.7 MB), on Windows with PHP 8.3 and MySQL 8.4:

| Step | Time | Result |
| --- | --- | --- |
| Copy of the database | under 1 s | |
| `php artisan migrate` | 1 s | Every old row is the same as before |
| New tables in MySQL | 11 s | |
| `app:copy-from-sqlite` | 2 s | All rows arrived (not the logins and the cache, which are made again) |
| `app:backup` on MySQL, and restore into another database | 2 s | All 70 tables are the same |
| `app:backup` on SQLite | under 1 s | The same |
| Every page with `APP_ENV=production` and `optimize` | | No page breaks, for a visitor and for the owner |

Not practiced: a real mail service, https with a real certificate, and the week with real people.
