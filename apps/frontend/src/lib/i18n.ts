export type LocaleCode = 'en' | 'dv' | 'ar' | 'fr' | 'es' | 'zh';

export const LOCALES: Array<{ code: LocaleCode; label: string; rtl: boolean }> = [
  { code: 'en', label: 'English', rtl: false },
  { code: 'dv', label: 'ދިވެހި (Dhivehi)', rtl: true },
  { code: 'ar', label: 'العربية (Arabic)', rtl: true },
  { code: 'fr', label: 'Français', rtl: false },
  { code: 'es', label: 'Español', rtl: false },
  { code: 'zh', label: '中文', rtl: false },
];

export const TRANSLATIONS: Record<LocaleCode, Record<string, string>> = {
  en: {
    search_placeholder: 'Search records or commands...',
    ai_assistant: 'AI Assistant',
    active_company: 'Active Company',
    sign_out: 'Sign out',
  },
  dv: {
    search_placeholder: 'ރެކޯޑު ނުވަތަ ކޮމާންޑް ހޯއްދަވާ...',
    ai_assistant: 'އޭއައި އެހީތެރިޔާ',
    active_company: 'މިހާރުގެ ކުންފުނި',
    sign_out: 'ނިކުމެވަޑައިގަންނަވާ',
  },
  ar: {
    search_placeholder: 'ابحث في السجلات أو الأوامر...',
    ai_assistant: 'المساعد الذكي',
    active_company: 'الشركة النشطة',
    sign_out: 'تسجيل الخروج',
  },
  fr: {
    search_placeholder: 'Rechercher des dossiers ou commandes...',
    ai_assistant: 'Assistant IA',
    active_company: 'Société active',
    sign_out: 'Déconnexion',
  },
  es: {
    search_placeholder: 'Buscar registros o comandos...',
    ai_assistant: 'Asistente IA',
    active_company: 'Empresa activa',
    sign_out: 'Cerrar sesión',
  },
  zh: {
    search_placeholder: '搜索记录或命令...',
    ai_assistant: 'AI 助手',
    active_company: '当前公司',
    sign_out: '退出登录',
  },
};

export function t(locale: LocaleCode, key: string): string {
  return TRANSLATIONS[locale]?.[key] ?? TRANSLATIONS.en[key] ?? key;
}

export function isRtlLocale(locale: LocaleCode): boolean {
  return LOCALES.find((l) => l.code === locale)?.rtl ?? false;
}
