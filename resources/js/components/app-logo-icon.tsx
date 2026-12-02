import crestUrl from '@/../images/amis-crest-80.png';

interface AppLogoIconProps {
    size?: number;
    className?: string;
}

export default function AppLogoIcon({ size = 32, className }: AppLogoIconProps) {
    return <img src={crestUrl} width={size} height={size} alt="Arusha Meru International School" className={className} />;
}
