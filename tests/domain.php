<?php
declare(strict_types=1);
require __DIR__ . '/../web/app/domain.php';
$checks = 0;
function check(bool $value, string $message): void {
    global $checks;
    $checks++;
    if (!$value) throw new RuntimeException($message);
}
function rejects(callable $fn, string $message): void {
    try { $fn(); } catch (AppError) { check(true, $message); return; }
    check(false, $message);
}
check(parse_duration('1:30') === 5400, 'Hours:minutes');
check(parse_duration('1,5') === 5400, 'German decimal hours');
check(parse_duration('1.5') === 5400, 'Decimal hours');
check(parse_duration('0:01') === 60, 'One minute');
check(parse_duration('24:00') === 86400, 'Full day');
foreach (['0', '-1', '1:75', '25', '1e2', '1:1', 'NaN'] as $value) rejects(fn() => parse_duration($value), 'Reject invalid duration ' . $value);
rejects(fn() => valid_date('2026-02-30'), 'Reject impossible date');
rejects(fn() => local_datetime('2026-03-29', '02:30'), 'Reject DST missing hour');
$spring = time_values(['date'=>'2026-03-29','mode'=>'range','start_time'=>'01:30','end_time'=>'03:30']);
check($spring[4] === 3600, 'Spring DST uses real elapsed time');
$fall = time_values(['date'=>'2026-10-25','mode'=>'range','start_time'=>'01:30','end_time'=>'03:30']);
check($fall[4] === 10800, 'Fall DST uses real elapsed time');
rejects(fn() => time_values(['date'=>'2026-12-17','mode'=>'range','start_time'=>'12:00','end_time'=>'11:00']), 'Reverse range');
$segments = split_interval(local_datetime('2026-12-17', '23:30')->getTimestamp(), local_datetime('2026-12-18', '00:30')->getTimestamp());
check(count($segments) === 2, 'Split timer at midnight');
check($segments[0][0] === '2026-12-17' && $segments[1][0] === '2026-12-18', 'Correct work dates');
check($segments[0][3] === 1800 && $segments[1][3] === 1800, 'Preserve elapsed seconds');
$segments = split_interval(local_datetime('2026-03-29', '00:00')->getTimestamp(), local_datetime('2026-03-30', '00:00')->getTimestamp());
check(count($segments) === 1 && $segments[0][3] === 23 * 3600, 'Spring day has 23 hours');
$segments = split_interval(local_datetime('2026-10-25', '00:00')->getTimestamp(), local_datetime('2026-10-26', '00:00')->getTimestamp());
check(count($segments) === 1 && $segments[0][3] === 25 * 3600, 'Fall day has 25 hours');
check(safe_csv('=HYPERLINK("bad")')[0] === "'", 'Escape spreadsheet formulas');
check(safe_csv("\t+SUM(A1)")[0] === "'", 'Escape hidden spreadsheet formulas');
check(safe_csv('Support') === 'Support', 'Keep ordinary text');
echo "$checks domain checks passed.\n";
