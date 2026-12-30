import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { type TeacherDashboardData } from '@/types/dashboard';
import { Link } from '@inertiajs/react';

/** A short list of things waiting for this person, each with a button to the page that handles it. */
export function TodoList({ todo }: { todo: TeacherDashboardData['todo'] }) {
    return (
        <section aria-labelledby="my-todo" className="space-y-3">
            <h2 id="my-todo" className="text-base font-semibold">
                To do
            </h2>
            <Card>
                <CardContent className="p-0">
                    {todo.length === 0 ? (
                        <p className="text-muted-foreground p-4 text-sm">Nothing waiting for you. Everything in your classes is up to date.</p>
                    ) : (
                        <ul className="divide-y">
                            {todo.map((t) => (
                                <li key={t.key} className="flex items-center justify-between gap-3 p-4">
                                    <div className="min-w-0">
                                        <p className="text-sm font-medium">{t.label}</p>
                                        <p className="text-muted-foreground truncate text-xs">{t.hint}</p>
                                    </div>
                                    <Button asChild variant="outline" size="sm" className="shrink-0 max-md:h-11">
                                        <Link href={t.href}>{t.action}</Link>
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                </CardContent>
            </Card>
        </section>
    );
}
