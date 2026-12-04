import { Head, router } from '@inertiajs/react';
import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useSupervisors } from '@/hooks/useCatalog';
import api from '@/lib/api';

type OpenCycle = {
    id: number;
    academic_year: string;
    semester: string;
    departmentName?: string | null;
};

const textareaClass =
    'w-full resize-y rounded-lg border border-input bg-background px-3 py-2 text-sm focus:outline-none focus:ring-1 focus:ring-ring';

/**
 * Quick create: a Project Space starts with just a title. Everything else
 * (description, proposal, files, team) is filled in inside the space.
 * Team invites are optional: when roll numbers and a cycle are given, a
 * team is created in that cycle (POST /teams requires a cycle_id) and each
 * roll number is invited (POST /teams/{id}/invite). Invite failures are
 * reported but never block opening the space.
 */
export default function ProjectCreate() {
    const { data: supervisors } = useSupervisors();
    const { data: cycles } = useQuery<OpenCycle[]>({
        queryKey: ['cycles-open'],
        queryFn: () => api.get('/cycles/open').then((r) => (Array.isArray(r.data) ? r.data : (r.data.data ?? []))),
    });

    const [title, setTitle] = useState('');
    const [supervisorId, setSupervisorId] = useState('');
    const [cycleId, setCycleId] = useState('');
    const [rollNumbers, setRollNumbers] = useState('');
    const [creating, setCreating] = useState(false);

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();

        if (!title.trim()) {
            toast.error('Give your project a title first.');

            return;
        }

        const rolls = rollNumbers
            .split(/[\s,]+/)
            .map((r) => r.trim())
            .filter(Boolean);

        if (rolls.length > 0 && !cycleId) {
            toast.error('Pick a cycle so the team can be created, or clear the roll numbers.');

            return;
        }

        setCreating(true);

        try {
            let teamId: number | undefined;

            if (rolls.length > 0 && cycleId) {
                try {
                    const teamRes = await api.post('/teams', { cycle_id: parseInt(cycleId) });
                    teamId = teamRes.data.id;

                    const failed: string[] = [];

                    for (const roll of rolls) {
                        try {
                            await api.post(`/teams/${teamId}/invite`, { roll_number: roll });
                        } catch {
                            failed.push(roll);
                        }
                    }

                    if (failed.length > 0) {
                        toast.warning(`Team created, but these roll numbers could not be invited: ${failed.join(', ')}`);
                    } else {
                        toast.success('Team created and invites sent');
                    }
                } catch (err: any) {
                    toast.warning(err?.response?.data?.message ?? 'The team could not be created; you can set it up later.');
                }
            }

            const res = await api.post('/projects', {
                title: title.trim(),
                space: true,
                ...(supervisorId ? { supervisor_id: parseInt(supervisorId) } : {}),
                ...(cycleId ? { cycle_id: parseInt(cycleId) } : {}),
                ...(teamId ? { team_id: teamId } : {}),
            });

            toast.success('Project space created');
            router.visit(`/projects/${res.data.id}/space`);
        } catch (err: any) {
            const errors = err?.response?.data?.errors;
            toast.error(errors ? Object.values(errors).flat().join(' ') : (err?.response?.data?.message ?? 'Could not create the project'));
        } finally {
            setCreating(false);
        }
    };

    return (
        <>
            <Head title="New project" />
            <div className="mx-auto w-full max-w-xl px-4 py-8 sm:px-6 lg:py-10">
                <header className="mb-8">
                    <h1 className="text-3xl font-semibold text-foreground">New project space</h1>
                    <p className="mt-2 text-sm text-muted-foreground">
                        Start with a title. You can write the proposal, add your logbook, files and discussion inside the space.
                    </p>
                </header>

                <form onSubmit={handleSubmit} className="space-y-5 rounded-xl border border-border bg-card p-5">
                    <div className="space-y-1.5">
                        <Label htmlFor="qc-title">
                            Title <span className="text-muted-foreground/70" aria-hidden="true">*</span>
                        </Label>
                        <Input
                            id="qc-title"
                            required
                            maxLength={255}
                            placeholder="e.g. Smart attendance system"
                            value={title}
                            onChange={(e) => setTitle(e.target.value)}
                            autoFocus
                        />
                    </div>

                    <div className="space-y-1.5">
                        <Label>Supervisor (optional)</Label>
                        <Select value={supervisorId} onValueChange={setSupervisorId}>
                            <SelectTrigger className="w-full">
                                <SelectValue placeholder="Select supervisor" />
                            </SelectTrigger>
                            <SelectContent>
                                {(supervisors ?? []).map((s: any) => (
                                    <SelectItem key={s.id} value={String(s.id)}>
                                        {s.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>

                    <div className="space-y-1.5">
                        <Label>Cycle (optional)</Label>
                        <Select value={cycleId} onValueChange={setCycleId}>
                            <SelectTrigger className="w-full">
                                <SelectValue placeholder="Select cycle" />
                            </SelectTrigger>
                            <SelectContent>
                                {(cycles ?? []).map((c) => (
                                    <SelectItem key={c.id} value={String(c.id)}>
                                        {c.academic_year} · {c.semester}
                                        {c.departmentName ? ` · ${c.departmentName}` : ''}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="qc-rolls">Team roll numbers (optional)</Label>
                        <textarea
                            id="qc-rolls"
                            rows={3}
                            className={textareaClass}
                            placeholder={'One roll number per line, e.g.\nUCSMG-001\nUCSMG-002'}
                            value={rollNumbers}
                            onChange={(e) => setRollNumbers(e.target.value)}
                        />
                        <p className="text-[13px] text-muted-foreground">
                            Teammates get an invite to confirm. A cycle is needed to form the team; invites can also be sent later.
                        </p>
                    </div>

                    <Button type="submit" size="lg" className="w-full" disabled={creating || !title.trim()}>
                        {creating ? 'Creating...' : 'Create project space'}
                    </Button>
                </form>
            </div>
        </>
    );
}
