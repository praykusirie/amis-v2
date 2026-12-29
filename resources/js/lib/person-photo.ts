export interface PersonPhoto {
    kind: 'student' | 'staff';
    id: number;
    has: boolean;
}

/** The authorized photo route for a person. Never a storage path. */
export function personPhotoUrl(photo: PersonPhoto): string {
    return photo.kind === 'student' ? `/students/${photo.id}/photo` : `/staff/${photo.id}/photo`;
}

/** Empty alt when the name is printed beside the picture (decorative); the name when the avatar stands alone. */
export function personPhotoAlt(name: string, decorative: boolean): string {
    return decorative ? '' : name;
}

/** Only a person with a photo gets an image; everyone else keeps the initials. */
export function personPhotoSrc(photo?: PersonPhoto): string | null {
    return photo?.has ? personPhotoUrl(photo) : null;
}
