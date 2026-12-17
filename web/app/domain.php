<?php
declare(strict_types=1);

final class AppError extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }
}

function text_field(array $input, string $key, int $max = 2000, bool $required = false): string
{
    $value = $input[$key] ?? '';
    if (!is_string($value) || strlen($value) > $max) {
        throw new AppError('Bitte prüfe das Feld „' . $key . '“.');
    }
    $value = trim($value);
    if ($required && $value === '') {
        throw new AppError('Bitte fülle alle Pflichtfelder aus.');
    }
    return $value;
}

function positive_id(mixed $value, bool $optional = false): ?int
{
    if ($optional && ($value === null || $value === '')) {
        return null;
    }
    if (filter_var($value, FILTER_VALIDATE_INT) === false || (int)$value < 1) {
        throw new AppError('Bitte wähle einen gültigen Eintrag aus.');
    }
    return (int)$value;
}

function valid_date(string $value): string
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('Europe/Berlin'));
    if (!$date || $date->format('Y-m-d') !== $value || $value < '2000-01-01' || $value > '2100-12-31') {
        throw new AppError('Bitte gib ein gültiges Datum ein.');
    }
    return $value;
}

function local_datetime(string $date, string $time): DateTimeImmutable
{
    valid_date($date);
    if (!preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d\z/D', $time)) {
        throw new AppError('Bitte gib eine gültige Uhrzeit ein.');
    }
    $value = $date . ' ' . $time;
    $result = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $value, new DateTimeZone('Europe/Berlin'));
    if (!$result || $result->format('Y-m-d H:i') !== $value) {
        throw new AppError('Diese Uhrzeit existiert wegen der Zeitumstellung nicht.');
    }
    return $result;
}

function parse_duration(string $value): int
{
    $value = trim($value);
    if (preg_match('/\A(\d{1,2}):([0-5]\d)\z/D', $value, $match)) {
        $seconds = ((int)$match[1] * 60 + (int)$match[2]) * 60;
    } elseif (preg_match('/\A\d{1,2}(?:[.,]\d{1,4})?\z/D', $value)) {
        $seconds = (int)round((float)str_replace(',', '.', $value) * 3600);
    } else {
        throw new AppError('Bitte gib die Dauer als Stunden:Minuten (1:30) oder Dezimalstunden (1,5) ein.');
    }
    if ($seconds < 1 || $seconds > 86400) {
        throw new AppError('Die Dauer muss größer als 0 und höchstens 24 Stunden sein.');
    }
    return $seconds;
}

function time_values(array $input): array
{
    $date = valid_date(text_field($input, 'date', 10, true));
    $mode = $input['mode'] ?? '';
    if ($mode === 'range') {
        $start = local_datetime($date, text_field($input, 'start_time', 5, true));
        $end = local_datetime($date, text_field($input, 'end_time', 5, true));
        if ($end <= $start) {
            throw new AppError('Die Endzeit muss nach der Startzeit liegen. Über Mitternacht bitte zwei Einträge anlegen.');
        }
        return [$date, 'range', $start->getTimestamp(), $end->getTimestamp(), $end->getTimestamp() - $start->getTimestamp()];
    }
    if ($mode === 'duration') {
        return [$date, 'duration', null, null, parse_duration(text_field($input, 'duration', 20, true))];
    }
    throw new AppError('Bitte wähle eine Eingabeart.');
}

/** Split a real interval at Berlin midnights, preserving seconds and DST changes. */
function split_interval(int $start, int $end): array
{
    if ($end <= $start) {
        $end = $start + 1;
    }
    $zone = new DateTimeZone('Europe/Berlin');
    $segments = [];
    while ($start < $end) {
        $local = (new DateTimeImmutable('@' . $start))->setTimezone($zone);
        $midnight = $local->modify('tomorrow')->setTime(0, 0)->getTimestamp();
        $segmentEnd = min($midnight, $end);
        $segments[] = [$local->format('Y-m-d'), $start, $segmentEnd, $segmentEnd - $start];
        $start = $segmentEnd;
    }
    return $segments;
}

function safe_csv(string $value): string
{
    return preg_match('/\A[\s\x00-\x1f]*[=+@-]/u', $value) ? "'" . $value : $value;
}
