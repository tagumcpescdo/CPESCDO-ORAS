export const RECRUITMENT_SERVICE_TITLES = [
  'Local Recruitment Activity',
  'Special Recruitment Activity',
]

export function normalizeServiceTitle(title) {
  return typeof title === 'string' ? title.trim().toLowerCase() : ''
}

export function isRecruitmentServiceTitle(title) {
  const normalizedTitle = normalizeServiceTitle(title)
  return RECRUITMENT_SERVICE_TITLES.some((serviceTitle) => normalizeServiceTitle(serviceTitle) === normalizedTitle)
}

export function isTemporarilyUnavailableServiceTitle(title) {
  return normalizeServiceTitle(title) === 'job posting'
}

export function getServiceCalendarLabel(title) {
  return isRecruitmentServiceTitle(title) ? 'Local & Special Recruitment Activities' : title
}

export function filterServiceCalendarSchedules(schedules, serviceTitle) {
  if (!serviceTitle) return schedules
  const allowedTitles = isRecruitmentServiceTitle(serviceTitle)
    ? new Set(RECRUITMENT_SERVICE_TITLES.map(normalizeServiceTitle))
    : new Set([normalizeServiceTitle(serviceTitle)])
  return schedules.filter((schedule) =>
    !schedule.is_client_booking
    || !schedule.service_title
    || allowedTitles.has(normalizeServiceTitle(schedule.service_title)))
}
