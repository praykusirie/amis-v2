import { Table, TableBody, TableCaption, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { roleLabel } from '@/lib/roles';
import { type PermissionCatalog, type RoleColumn } from '@/types';
import { Check, Minus } from 'lucide-react';

/** Read-only wide-screen matrix. Cells say "Yes" or "No" to screen readers; the icon is decoration. */
export function CompareRolesTable({ roles, catalog }: { roles: RoleColumn[]; catalog: PermissionCatalog }) {
    return (
        <div className="overflow-x-auto rounded-lg border">
            <Table>
                <TableCaption className="sr-only">Which roles hold which permissions. Read-only; change a role on the Edit tab.</TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead scope="col" className="bg-background sticky left-0 min-w-56">
                            Permission
                        </TableHead>
                        {roles.map((r) => (
                            <TableHead key={r.name} scope="col" className="text-center whitespace-normal">
                                {roleLabel(r.name)}
                            </TableHead>
                        ))}
                    </TableRow>
                </TableHeader>
                {Object.entries(catalog).map(([module, perms]) => (
                    <TableBody key={module}>
                        <TableRow className="bg-muted/50">
                            <TableHead scope="colgroup" colSpan={roles.length + 1} className="text-xs uppercase">
                                {module}
                            </TableHead>
                        </TableRow>
                        {Object.entries(perms).map(([key, label]) => (
                            <TableRow key={key}>
                                <TableHead scope="row" className="bg-background sticky left-0 font-normal whitespace-normal">
                                    {label}
                                </TableHead>
                                {roles.map((r) => {
                                    const has = r.permissions.includes(key);

                                    return (
                                        <TableCell key={r.name} className="text-center">
                                            {has ? (
                                                <Check className="mx-auto size-4" aria-hidden />
                                            ) : (
                                                <Minus className="text-muted-foreground mx-auto size-4" aria-hidden />
                                            )}
                                            <span className="sr-only">{has ? 'Yes' : 'No'}</span>
                                        </TableCell>
                                    );
                                })}
                            </TableRow>
                        ))}
                    </TableBody>
                ))}
            </Table>
        </div>
    );
}
