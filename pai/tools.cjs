'use strict';

// Read-only routes. Arguments can only narrow the snapshot scoped by PHP.
const routes = {
    list_tasks: 'tugas', get_schedule: 'jadwal', list_announcements: 'pengumuman', get_progress: 'progres',
};
const ranges = ['semua', 'hari_ini', 'besok', 'minggu_ini', 'minggu_depan'];
const statuses = ['belum', 'selesai', 'semua'];
const tools = Object.entries(routes).map(([name, intent]) => ({
    type: 'function', function: {
        name, description: 'Baca ' + intent + ' pengguna dari PUTU.',
        parameters: {
            type: 'object', additionalProperties: false,
            properties: { range: { type: 'string', enum: ranges },
                ...(intent === 'tugas' && { status: { type: 'string', enum: statuses } }) },
            required: ['range'],
        },
    },
}));

function readCall(calls) {
    // Composite requests go back through the JSON briefing route, never partially execute.
    if (!Array.isArray(calls) || calls.length !== 1) return null;
    const call = calls[0];
    const name = call?.function?.name;
    if (call?.type !== 'function' || typeof call.id !== 'string' || !/^[\w-]{1,128}$/.test(call.id)
        || typeof name !== 'string' || !Object.hasOwn(routes, name)
        || typeof call.function.arguments !== 'string' || call.function.arguments.length > 256) return null;
    let args;
    try { args = JSON.parse(call.function.arguments); } catch { return null; }
    if (!ranges.includes(args?.range) || Object.keys(args).some(k => k !== 'range'
        && !(name === 'list_tasks' && k === 'status' && statuses.includes(args.status)))) return null;
    return {
        route: { intent: routes[name], ...args },
        call: { id: call.id, type: 'function', function: { name, arguments: call.function.arguments } },
    };
}

function messages(system, data, call) {
    const { records, ...context } = data;
    return [
        { role: 'system', content: system },
        { role: 'user', content: JSON.stringify(call ? context : data) },
        ...(call ? [
            { role: 'assistant', content: null, tool_calls: [call] },
            { role: 'tool', tool_call_id: call.id, content: JSON.stringify({ records }) },
        ] : []),
    ];
}

module.exports = { tools, readCall, messages };
