import crestUrl from '@/../images/amis-crest-80.png';
import fullLogoUrl from '@/../images/amis-web-logo-304x73.png';
import { useSidebar } from '@/components/ui/sidebar';

export default function AppLogo() {
    const { state } = useSidebar();
    const expanded = state === 'expanded';

    return expanded ? (
        <img src={fullLogoUrl} width={180} height={43} alt="Arusha Meru International School" className="max-w-[180px] object-contain" />
    ) : (
        <img src={crestUrl} width={32} height={32} alt="Arusha Meru International School" />
    );
}
