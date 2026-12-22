import { BriefcaseBusiness, GraduationCap, UsersRound } from 'lucide-react'

const recruitmentPrebookingPolicies = new Map([
  ['local recruitment activity', {
    requirements: ["Mayor's Permit"],
    paymentInstructions: 'After paying through the Accounting Office, upload a clear photo or scan of the official receipt.',
  }],
  ['special recruitment activity', {
    requirements: ["Mayor's Permit", 'Valid DMW permit or applicable DMW recruitment document'],
    paymentInstructions: 'After paying through the Accounting Office, upload a clear photo or scan of the official receipt.',
  }],
])

const servicesWithoutPrebooking = new Set(['career guidance', 'skills and training'])

export function serviceRequiresPrebooking(serviceTitle) {
  return !servicesWithoutPrebooking.has(String(serviceTitle || '').trim().toLowerCase())
}

export function getPrebookingPolicy(serviceTitle) {
  return recruitmentPrebookingPolicies.get(String(serviceTitle || '').trim().toLowerCase()) || null
}

export function serviceHasPostNocDocuments(serviceTitle) {
  return recruitmentPrebookingPolicies.has(String(serviceTitle || '').trim().toLowerCase())
}

export const serviceDivisions = [
  {
    id: 'career',
    title: 'Career Development',
    description: 'Find guidance for school-to-work transitions, career planning, and workplace preparation.',
    image: '/division-career.jpg',
    icon: GraduationCap,
    services: [
      { title: 'Career Guidance (Grades 6, 10, and 12)', serviceTitle: 'Career guidance', activity: 'career-guidance', description: 'Career guidance sessions for students in Grades 6, 10, and 12.' },
      { title: 'Work Immersion Deployment', serviceTitle: 'Career guidance', activity: 'work-immersion', description: 'Work immersion orientation and deployment support for schools.' },
      { title: 'Labor Education for Graduating Students', serviceTitle: 'Career guidance', activity: 'labor-education', description: 'Prepare graduating students with practical labor education.' },
    ],
  },
  {
    id: 'employment',
    title: 'Labor and Employment',
    description: 'Get connected to employment assistance, local recruitment, and special overseas recruitment.',
    image: '/division-employment.jpg',
    icon: BriefcaseBusiness,
    services: [
      { title: 'Employment Assistance', serviceTitle: 'Employment assistance', description: 'Get guidance and support with your next employment step.' },
      { title: 'Local Recruitment Activity (LRA)', serviceTitle: 'Local Recruitment Activity', description: 'Coordinate local recruitment activities and connect employers with job seekers.' },
      { title: 'Special Overseas Recruitment Activity (SRA)', serviceTitle: 'Special Recruitment Activity', recruitmentType: 'overseas', description: 'Support for overseas employers arranging recruitment activities and hiring opportunities.' },
    ],
  },
  {
    id: 'training',
    title: 'Training and Livelihood',
    description: 'Explore skills development, training programs, and livelihood support.',
    image: '/division-training.jpg',
    icon: UsersRound,
    services: [
      { title: 'Skills and Training', serviceTitle: 'Skills and training', description: 'Explore skills development, training programs, and livelihood support.' },
    ],
  },
]

export function getBookingServiceOptions(services) {
  const serviceByTitle = new Map(services.map((service) => [service.title.trim().toLowerCase(), service]))
  const options = serviceDivisions.flatMap((division) => division.services.flatMap((offering) => {
    const service = serviceByTitle.get(offering.serviceTitle.trim().toLowerCase())
    if (!service) return []
    const activityKey = offering.activity || offering.recruitmentType || 'default'
    return [{
      value: `${service.id}:${activityKey}`,
      serviceId: String(service.id),
      label: offering.title,
      careerActivity: offering.activity || '',
      recruitmentType: offering.recruitmentType || '',
    }]
  }))
  const configuredServiceIds = new Set(options.map((option) => option.serviceId))
  const additionalOptions = services
    .filter((service) => !configuredServiceIds.has(String(service.id)))
    .map((service) => ({
      value: `${service.id}:default`,
      serviceId: String(service.id),
      label: service.title,
      careerActivity: '',
      recruitmentType: '',
    }))
  return [...options, ...additionalOptions]
}
