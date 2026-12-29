import dayjs from '@/dayjs';
import { activeLocale } from '@/language';
import { blank } from '@/lib/helpers';
import { formatFullNumber } from '@/lib/utils';
import { timeFormat, userTimezone } from '@/preferences';
import type { DateRange } from '@/types/analytics';

/**
 * A dayjs instance bound to the current language. `dayjs.locale()` is global and
 * not reactive, so reading the ref here is what makes a computed re-run when the
 * language changes instead of serving the previous one from cache.
 */
const localized = (value?: dayjs.ConfigType) =>
    dayjs(value).locale(activeLocale.value.toLowerCase());

/**
 * The dayjs token for a clock time in the user's chosen format. Every time the
 * app shows goes through here, so the Preferences setting reaches all of them.
 */
const timeToken = (): string =>
    timeFormat.value === '12h' ? 'h:mm A' : 'HH:mm';

/** The signed-in user's time zone (`users.timezone`), never the browser's. */
const getUserTimezone = (): string => userTimezone.value;

/**
 * Now as a wall clock in the user's zone, parsed like `localized(value)`, so a
 * local datetime compares against it in the same zone.
 */
const userNow = () =>
    localized(dayjs().tz(getUserTimezone()).format('YYYY-MM-DDTHH:mm:ss'));

/** A period's first day with only what its last day does not already say. */
const rangeStart = (range: DateRange): string => {
    const start = localized(range.start);
    const end = localized(range.end);

    if (start.year() !== end.year()) {
        return start.format('D MMM YYYY');
    }

    if (start.month() !== end.month()) {
        return start.format('D MMM');
    }

    return start.format('D');
};

/** A period with its last day in full: "25 – 31 Oct 2026", or the day alone when it is one day. */
const dayMonthYearRange = (range: DateRange): string =>
    spanOf(range, 'D MMM YYYY');

/** A period ending on its last day in `endFormat`, the day alone when the period is one day. */
const spanOf = (range: DateRange, endFormat: string): string => {
    const end = localized(range.end).format(endFormat);

    if (range.start === range.end) {
        return end;
    }

    return `${rangeStart(range)} – ${end}`;
};

/** Whether a period starts and ends in the year `other` ends in. */
const withinYearOf = (range: DateRange, other: DateRange): boolean => {
    const year = localized(other.end).year();

    return (
        localized(range.start).year() === year &&
        localized(range.end).year() === year
    );
};

/**
 * `{ year: 'numeric' }` when the instant falls in another year than now, in
 * that zone, so an `Intl` date shows the year only when it is not obvious.
 */
const yearUnlessCurrent = (
    instant: dayjs.Dayjs,
    timezone: string,
): Intl.DateTimeFormatOptions =>
    instant.tz(timezone).year() === dayjs().tz(timezone).year()
        ? {}
        : { year: 'numeric' };

const monthDayFormat = (year: number): Intl.DateTimeFormatOptions => {
    if (year === userNow().year()) {
        return { month: 'short', day: 'numeric' };
    }

    return { month: 'short', day: 'numeric', year: 'numeric' };
};

const localMonthDayTime = (value: string): string => {
    const instant = localized(value);
    const day = new Intl.DateTimeFormat(
        activeLocale.value,
        monthDayFormat(instant.year()),
    ).format(instant.toDate());

    return `${day}, ${instant.format(timeToken())}`;
};

/** Resolve scheduled local datetime for platform previews, else now. */
const resolvePreviewPostedAt = (postedAt?: string | null) => {
    if (postedAt) {
        const parsed = localized(postedAt);
        if (parsed.isValid()) {
            return parsed;
        }
    }

    return userNow();
};

export default {
    timeToken,

    /**
     * A wall-clock "HH:mm" (a posting slot, a picked time) in the user's format.
     */
    formatClockTime(time: string): string {
        return localized(`2000-01-01T${time}`).format(timeToken());
    },

    /**
     * The label of an hour option ("00"–"23") in a time picker: "09" on a
     * 24-hour clock, "9 AM" on a 12-hour one.
     */
    formatHourOption(hour: string): string {
        return timeFormat.value === '12h'
            ? localized(`2000-01-01T${hour}:00`).format('h A')
            : hour;
    },

    /**
     * The hour part of a split hour/minute picker: "09" or "9". Pair it with
     * `formatMeridiem` after the minutes on a 12-hour clock.
     */
    formatHourPart(hour: string): string {
        return timeFormat.value === '12h'
            ? localized(`2000-01-01T${hour}:00`).format('h')
            : hour;
    },

    /** "AM" / "PM" for an hour on a 12-hour clock, empty on a 24-hour one. */
    formatMeridiem(hour: string): string {
        return timeFormat.value === '12h'
            ? localized(`2000-01-01T${hour}:00`).format('A')
            : '';
    },

    formatDate(date: string | null | undefined) {
        if (!date) return '-';
        return dayjs.utc(date).tz(getUserTimezone()).format('LL');
    },

    /**
     * Format a calendar date (expiry, due date, etc.) without shifting the day
     * across timezones. Use for values stored as UTC midnight that represent a
     * chosen calendar day rather than an exact instant.
     */
    formatDateOnly(date: string | null | undefined) {
        if (!date) {
            return '-';
        }

        return dayjs.utc(date).format('LL');
    },

    /** A card's expiry as cards print it: `MM/YYYY`. */
    formatCardExpiry(month: number, year: number): string {
        return dayjs(`${year}-${month}`, 'YYYY-M').format('MM/YYYY');
    },

    formatDateTime(date: string | null | undefined) {
        if (!date) {
            return '—';
        }

        return dayjs
            .utc(date)
            .tz(getUserTimezone())
            .locale(activeLocale.value.toLowerCase())
            .format(`LL ${timeToken()}`);
    },

    /**
     * An instant as short month + day + clock time in the user's zone
     * ("Oct 15, 12:53 PM"), with the year only when it is not the current one.
     */
    formatMonthDayTime(date: string | null | undefined): string {
        if (blank(date)) {
            return '—';
        }

        return localMonthDayTime(
            dayjs.utc(date).tz(getUserTimezone()).format('YYYY-MM-DDTHH:mm:ss'),
        );
    },

    formatDateShort(date: string | null | undefined) {
        if (!date) return '—';
        return dayjs
            .utc(date)
            .tz(getUserTimezone())
            .locale(activeLocale.value.toLowerCase())
            .format('D MMM');
    },

    /**
     * Format a local (already timezone-converted) datetime string.
     * Use for datetime-local values and other non-UTC inputs.
     */
    formatLocalDateTime(date: string | null | undefined) {
        if (!date) {
            return '—';
        }

        return dayjs(date).format(`ll ${timeToken()}`);
    },

    /**
     * A local datetime as short month + day + clock time ("Oct 1, 00:47"), with
     * the year only when it is not the current one.
     */
    formatLocalMonthDayTime: localMonthDayTime,

    /**
     * Weekday + month + day of a UTC instant in an explicit time zone, in the
     * active locale's order ("Thursday, October 29"), with the year only when
     * it is not the current one.
     */
    formatWeekdayMonthDay(date: string, timezone: string): string {
        const instant = dayjs.utc(date);

        return new Intl.DateTimeFormat(activeLocale.value, {
            weekday: 'long',
            month: 'long',
            day: 'numeric',
            ...yearUnlessCurrent(instant, timezone),
            timeZone: timezone,
        }).format(instant.toDate());
    },

    /**
     * Format a local date-only value (YYYY-MM-DD or Date) with the active locale.
     */
    formatLocalDate(date: string | Date | null | undefined) {
        if (!date) {
            return '—';
        }

        return localized(date).format('LL');
    },

    /**
     * Short day + month for chart axes (day-first so locales keep natural order).
     */
    formatMonthDay(date: string | Date) {
        return localized(date).format('D MMM');
    },

    /** The day and month in numbers, in the language's own order: "04/12", "12/04", "04.12". */
    formatNumericMonthDay(date: string) {
        return new Intl.DateTimeFormat(activeLocale.value, {
            day: '2-digit',
            month: '2-digit',
        }).format(localized(date).toDate());
    },

    /** A weekday by its number (0 = Sunday), short: "Mon". */
    formatShortWeekday(weekday: number) {
        return localized().day(weekday).format('ddd');
    },

    formatDayMonthYear(date: string | Date) {
        return localized(date).format('D MMM YYYY');
    },

    /**
     * A period as Insights prints it, naming its month and year once when both
     * ends share them: "25 – 31 Oct 2026", "28 Sep – 4 Oct 2026",
     * "28 Dec 2025 – 3 Jan 2026".
     */
    formatDayMonthYearRange(range: DateRange): string {
        return dayMonthYearRange(range);
    },

    /**
     * The period compared with `current`, without the year when it falls in
     * the same one: "18 – 24 Oct" next to "25 – 31 Oct 2026".
     */
    formatComparedRange(range: DateRange, current: DateRange): string {
        if (!withinYearOf(range, current)) {
            return dayMonthYearRange(range);
        }

        return spanOf(range, 'D MMM');
    },

    /**
     * Short month + day + year for chart tooltips (locale-aware via L).
     */
    formatMonthDayYear(date: string | Date) {
        return localized(date).format('L');
    },

    formatPreviewDate(postedAt?: string | null) {
        return resolvePreviewPostedAt(postedAt).format('ll');
    },

    /**
     * @param justNowLabel Localized fallback when no schedule is set (e.g. common.just_now).
     */
    formatPreviewPostedAt(postedAt?: string | null, justNowLabel?: string) {
        if (!postedAt && justNowLabel) {
            return justNowLabel;
        }

        return resolvePreviewPostedAt(postedAt).from(userNow());
    },

    /**
     * @param todayLabel Localized same-day prefix (e.g. common.date_range_picker.today).
     */
    formatDiscordPreview(postedAt?: string | null, todayLabel?: string) {
        const instant = resolvePreviewPostedAt(postedAt);

        if (instant.isSame(userNow(), 'day')) {
            return todayLabel
                ? `${todayLabel} · ${instant.format(timeToken())}`
                : instant.format(timeToken());
        }

        return instant.format(`ll ${timeToken()}`);
    },

    formatTime(date: string | null | undefined) {
        if (!date) return '-';
        return dayjs.utc(date).tz(getUserTimezone()).format(timeToken());
    },

    /**
     * Local time (e.g. "4:21 PM") of a UTC instant in an explicit time zone.
     */
    formatTimeInTimezone(date: string, timezone: string) {
        return dayjs
            .utc(date)
            .tz(timezone)
            .locale(activeLocale.value.toLowerCase())
            .format(timeToken());
    },

    /**
     * Short month and day in the active locale's order, then the time ("Oct 1,
     * 4:21 PM", "1 de out., 16:21") of a UTC instant in an explicit time zone,
     * with the year only when it is not the current one.
     */
    formatMonthDayTimeInTimezone(date: string, timezone: string): string {
        const instant = dayjs.utc(date);
        const day = new Intl.DateTimeFormat(activeLocale.value, {
            month: 'short',
            day: 'numeric',
            ...yearUnlessCurrent(instant, timezone),
            timeZone: timezone,
        }).format(instant.toDate());

        return `${day}, ${this.formatTimeInTimezone(date, timezone)}`;
    },

    /**
     * Date and time (e.g. "October 1, 2026 4:21 PM") of a UTC instant in an
     * explicit time zone.
     */
    formatDateTimeInTimezone(date: string, timezone: string) {
        return dayjs
            .utc(date)
            .tz(timezone)
            .locale(activeLocale.value.toLowerCase())
            .format(`LL ${timeToken()}`);
    },

    formatDateTimeForApi(date: string) {
        // Convert from user timezone to UTC for API
        return dayjs
            .tz(date, getUserTimezone())
            .utc()
            .format('YYYY-MM-DD HH:mm:ss');
    },

    formatDateTimeForDatePicker(date: string) {
        // Convert from UTC to user timezone for display
        if (!date) return dayjs().tz(getUserTimezone());
        return dayjs.utc(date).tz(getUserTimezone());
    },

    /** Whether a UTC instant is behind now, compared as instants (the zone does not matter). */
    hasPassed(date: string) {
        return dayjs.utc(date).isBefore(dayjs());
    },

    diffForHumans(date: string) {
        return dayjs().to(dayjs.utc(date));
    },

    formatTimelineDate(dateStr: string) {
        const d = dayjs(dateStr);
        return {
            day: d.date(),
            month: d.format('MMM'),
            year: d.year(),
        };
    },

    formatDuration(duration: string) {
        // Duration comes in format "HH:mm:ss"
        const [hours, minutes] = duration.split(':');
        const h = parseInt(hours, 10);
        const m = parseInt(minutes, 10);

        if (h > 0) {
            return `${h}h ${m}min`;
        }
        return `${m}min`;
    },

    formatMedicalRecordDuration(startAt: string, duration: string | null) {
        const startTime = this.formatTime(startAt);

        if (!duration) {
            return startTime;
        }

        const formattedDuration = this.formatDuration(duration);
        return `${startTime} (${formattedDuration})`;
    },

    /**
     * Converte horário de appointment de UTC para timezone do usuário
     * Específico para agenda onde date e time vêm separados do banco
     * @param date - Data no formato YYYY-MM-DD
     * @param time - Horário no formato HH:mm:ss
     * @returns Horário formatado no timezone do usuário (HH:mm)
     */
    convertAppointmentTimeToUserTimezone(date: string, time: string): string {
        return dayjs
            .utc(`${date} ${time}`)
            .tz(getUserTimezone())
            .format('HH:mm');
    },

    /**
     * Converte horário de appointment de UTC para timezone do usuário e retorna objeto dayjs
     * Útil para cálculos de posicionamento na agenda
     * @param date - Data no formato YYYY-MM-DD
     * @param time - Horário no formato HH:mm:ss
     * @returns Objeto dayjs no timezone do usuário
     */
    getAppointmentDateTimeInUserTimezone(date: string, time: string) {
        return dayjs.utc(`${date} ${time}`).tz(getUserTimezone());
    },

    /**
     * Formata o nome do mês e ano
     * @param month - Número do mês (1-12)
     * @param year - Ano (ex: 2025)
     * @returns String formatada (ex: "Fev/2025")
     */
    formatMonthYear(month: number, year: number): string {
        return localized(new Date(year, month - 1, 1)).format('MMM YYYY');
    },

    formatShortMonth(month: number): string {
        return localized(new Date(2026, month - 1, 1)).format('MMM');
    },

    formatAge(birthDate: string): string {
        return dayjs().from(dayjs(birthDate), true);
    },

    /**
     * Formata tempo decorrido em segundos para formato de stopwatch HH:MM:SS
     * @param seconds - Tempo decorrido em segundos
     * @returns String formatada (ex: "02:30:45", "00:05:12")
     */
    formatStopwatch(seconds: number): string {
        return dayjs.duration(seconds, 'seconds').format('HH:mm:ss');
    },

    /**
     * Calcula tempo decorrido entre uma data UTC e o momento atual no timezone do usuário
     * @param startDateTime - Data/hora de início em UTC (ISO string)
     * @returns Tempo decorrido em segundos
     */
    getElapsedSeconds(startDateTime: string): number {
        const startTime = dayjs.utc(startDateTime).tz(getUserTimezone());
        const now = dayjs().tz(getUserTimezone());
        return now.diff(startTime, 'seconds');
    },

    /**
     * When the app was built, short enough for one sidebar line, in the user's
     * zone and language, always with dots: "26.11.2026 14:32" in pt-BR,
     * "11.26.2026 2:32 PM" in en.
     */
    formatBuildDate(date: string): string {
        const builtAt = dayjs.utc(date).tz(getUserTimezone());
        const day = new Intl.DateTimeFormat(activeLocale.value, {
            day: '2-digit',
            month: '2-digit',
            year: 'numeric',
            timeZone: getUserTimezone(),
        })
            .formatToParts(builtAt.toDate())
            .filter((part) => part.type !== 'literal')
            .map((part) => part.value)
            .join('.');

        return `${day} ${builtAt.locale(activeLocale.value.toLowerCase()).format(timeToken())}`;
    },

    /** The signed-in user's time zone (`users.timezone`), never the browser's. */
    getUserTimezone,

    /** Now as a wall clock in the user's zone, never the browser clock. */
    userNow,

    /**
     * Formata uma data para o formato YYYY-MM-DD (usado em DatePicker)
     * Evita problemas de timezone ao não criar objeto Date
     * @param date - Data no formato YYYY-MM-DD ou ISO string
     * @returns Data no formato YYYY-MM-DD
     */
    formatDateForInput(date: string): string {
        return dayjs(date).format('YYYY-MM-DD');
    },

    /**
     * Converte uma data UTC para o formato esperado por inputs HTML `datetime-local`
     * (YYYY-MM-DDTHH:mm:00) no timezone do usuário.
     * @param date - Data em UTC (ISO string) ou nulo
     * @returns String no formato YYYY-MM-DDTHH:mm:00 ou string vazia quando não houver data
     */
    formatUtcForDateTimeLocalInput(date: string | null | undefined): string {
        if (!date) return '';
        return dayjs
            .utc(date)
            .tz(getUserTimezone())
            .format('YYYY-MM-DDTHH:mm:00');
    },

    /**
     * The "YYYY-MM-DDTHH:mm" wall clock of a UTC instant in a zone.
     */
    utcToWallClock(value: string, timezone: string): string {
        return dayjs.utc(value).tz(timezone).format('YYYY-MM-DDTHH:mm');
    },

    /**
     * The next full hour in a zone, as a "YYYY-MM-DDTHH:mm" wall clock.
     */
    nextFullHour(timezone: string): string {
        return dayjs()
            .tz(timezone)
            .add(1, 'hour')
            .startOf('hour')
            .format('YYYY-MM-DDTHH:mm');
    },

    /**
     * The UTC instant (ISO 8601) of a "YYYY-MM-DDTHH:mm" wall clock in a zone.
     */
    wallClockToUtc(value: string, timezone: string): string {
        return dayjs.tz(value, timezone).utc().format();
    },

    /**
     * Format a span of minutes in its largest fitting unit: minutes under an
     * hour, hours under two days, then days (e.g. "45 min", "26 h", "3 days").
     */
    formatElapsedMinutes(minutes: number): string {
        const elapsed = dayjs.duration(minutes, 'minutes');

        if (elapsed.asHours() < 1) {
            return `${formatFullNumber(Math.round(elapsed.asMinutes()))} min`;
        }

        if (elapsed.asDays() < 2) {
            return `${formatFullNumber(Math.round(elapsed.asHours()))} h`;
        }

        return `${formatFullNumber(Math.round(elapsed.asDays()))} days`;
    },

    /**
     * Format seconds as a clock (m:ss, or h:mm:ss past one hour).
     * For media badges and stopwatches (e.g. "5:30", "1:05:30").
     */
    formatClock(seconds: number): string {
        const d = dayjs.duration(Math.round(seconds), 'seconds');

        return d.asHours() >= 1 ? d.format('H:mm:ss') : d.format('m:ss');
    },

    /**
     * Format seconds as short words (e.g. "45s", "5min", "5min 30s").
     */
    formatDurationWords(seconds: number): string {
        const s = Math.round(seconds);
        if (s < 60) {
            return `${s}s`;
        }

        const m = Math.floor(s / 60);
        const rem = s % 60;

        return rem === 0 ? `${m}min` : `${m}min ${rem}s`;
    },

    /**
     * Format a duration in milliseconds (e.g. "—", "500ms", "1.5s", "2m 30s").
     */
    formatDurationMs(ms: number | null | undefined): string {
        if (ms == null) {
            return '—';
        }
        if (ms < 1000) {
            return `${Math.round(ms)}ms`;
        }

        const seconds = ms / 1000;
        if (seconds < 60) {
            return `${seconds.toFixed(1)}s`;
        }

        const minutes = Math.floor(seconds / 60);

        return `${minutes}m ${Math.round(seconds % 60)}s`;
    },
};
