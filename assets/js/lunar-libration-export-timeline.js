const clamp = (value, minimum, maximum) => Math.max(minimum, Math.min(maximum, value));
const dateFormatters = new Map();

export function lunarExportFramePlan(secondsPerLunation, lunationCount, fps = 30) {
  const cycles = clamp(Math.trunc(Number(lunationCount) || 1), 1, 4);
  const frameRate = Math.max(1, Math.trunc(Number(fps) || 30));
  const duration = Math.max(0, Number(secondsPerLunation) || 0) * cycles;
  const frameCount = Math.max(1, Math.round(duration * frameRate));
  return {
    lunationCount: cycles,
    fps: frameRate,
    duration: frameCount / frameRate,
    frameCount,
    timestampForFrame: frameIndex => frameIndex / frameRate,
  };
}

export function lunarExportTimelinePosition(progress, lunationCount, loopBlendFraction) {
  const cycles = clamp(Math.trunc(Number(lunationCount) || 1), 1, 4);
  const bounded = clamp(Number(progress) || 0, 0, 1);
  const scaled = bounded * cycles;
  const cycleIndex = Math.min(cycles - 1, Math.floor(scaled));
  const cycleProgress = cycleIndex === cycles - 1 && bounded === 1 ? 1 : scaled - cycleIndex;
  const closingFraction = clamp(Number(loopBlendFraction) || 0, 0, 0.1) / cycles;
  const closingStart = 1 - closingFraction;
  return {
    cycleIndex,
    cycleProgress,
    closingBlend: closingFraction > 0 && bounded > closingStart
      ? clamp((bounded - closingStart) / closingFraction, 0, 1)
      : 0,
  };
}

export function lunarExportDateLabel(timestamp, timeZone = 'UTC') {
  const instant = new Date(Number(timestamp));
  if (!Number.isFinite(instant.getTime())) return '--/--/----';
  const key = String(timeZone || 'UTC');
  let formatter = dateFormatters.get(key);
  if (!formatter) {
    try {
      formatter = new Intl.DateTimeFormat('en-GB-u-ca-gregory-nu-latn', {
        day: '2-digit', month: '2-digit', year: 'numeric', timeZone: key,
      });
    } catch (error) {
      formatter = new Intl.DateTimeFormat('en-GB-u-ca-gregory-nu-latn', {
        day: '2-digit', month: '2-digit', year: 'numeric', timeZone: 'UTC',
      });
    }
    dateFormatters.set(key, formatter);
  }
  const parts = Object.fromEntries(formatter.formatToParts(instant).map(part => [part.type, part.value]));
  return `${parts.day}/${parts.month}/${parts.year.padStart(4, '0')}`;
}
