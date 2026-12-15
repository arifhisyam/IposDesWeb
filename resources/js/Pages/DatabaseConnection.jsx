import React, { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import DesktopModal from '../Components/Desktop/DesktopModal';
import { BITMAPS } from '../Components/Desktop/AssetMap';

export default function DatabaseConnection({
    profiles = [],
    activeConnection = {},
    isAuthenticated = false,
    hasSelectedDb = false,
    canDelete = false,
}) {
    const [hostInput, setHostInput] = useState(activeConnection.host || '127.0.0.1');
    const [selectedId, setSelectedId] = useState(activeConnection.id || profiles[0]?.id || null);
    const [profileList, setProfileList] = useState(profiles);
    const [feedback, setFeedback] = useState(null);
    const [scanning, setScanning] = useState(false);
    const [testing, setTesting] = useState(false);

    const [showCreateModal, setShowCreateModal] = useState(false);
    const [showServerModal, setShowServerModal] = useState(false);
    const [showDeleteModal, setShowDeleteModal] = useState(false);
    const [deleteName, setDeleteName] = useState('');
    const [deleteError, setDeleteError] = useState('');

    const createForm = useForm({
        name: '',
        host: hostInput,
    });

    const serverForm = useForm({
        name: '',
        display_name: '',
        driver: 'mysql',
        host: '127.0.0.1',
        port: '3306',
        database: 'dbkasir',
        username: 'root',
        password: '',
    });

    const selectedProfile = profileList.find((p) => p.id === selectedId) || profileList[0] || null;

    const handleScanLocal = async () => {
        setScanning(true);
        setFeedback(null);
        try {
            const csrf = document.querySelector('meta[name="csrf-token"]')?.content || getCookie('XSRF-TOKEN');
            const res = await fetch('/database-connection/scan', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': csrf || '',
                },
            });
            const data = await res.json();
            if (data.profiles) {
                setProfileList(data.profiles);
                if (!selectedId && data.profiles.length > 0) {
                    setSelectedId(data.profiles[0].id);
                }
            }
            setFeedback({ ok: Boolean(data.ok), message: data.message || 'Database lokal dipindai.' });
        } catch (err) {
            setFeedback({ ok: false, message: 'Gagal memindai database lokal.' });
        } finally {
            setScanning(false);
        }
    };

    const handleTestSelected = async (customPayload = null) => {
        const target = customPayload || selectedProfile;
        if (!target) {
            setFeedback({ ok: false, message: 'Pilih database terlebih dahulu.' });
            return;
        }
        setTesting(true);
        setFeedback(null);
        try {
            const csrf = getCookie('XSRF-TOKEN');
            const res = await fetch('/database-connection/test', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': csrf || '',
                },
                body: JSON.stringify({
                    driver: target.driver,
                    host: target.host || '127.0.0.1',
                    port: target.port || '',
                    database: target.database_path || target.database,
                    username: target.username || '',
                    password: target.password || '',
                }),
            });
            const data = await res.json();
            setFeedback({
                ok: Boolean(data.ok),
                message: data.server_version ? `${data.message} (v${data.server_version})` : data.message,
            });
        } catch {
            setFeedback({ ok: false, message: 'Terjadi kesalahan saat menguji koneksi.' });
        } finally {
            setTesting(false);
        }
    };

    const handleSelectDatabase = () => {
        if (!selectedId) {
            setFeedback({ ok: false, message: 'Silakan pilih salah satu database pada daftar.' });
            return;
        }
        router.post('/database-connection/select', { connection_id: selectedId });
    };

    const handleDeleteDatabase = (e) => {
        e.preventDefault();
        setDeleteError('');
        router.delete(`/database-connection/${selectedId}`, {
            data: { confirm_name: deleteName },
            preserveScroll: true,
            onSuccess: (page) => {
                setShowDeleteModal(false);
                setDeleteName('');
                if (page.props?.profiles) {
                    setProfileList(page.props.profiles);
                    setSelectedId(page.props.profiles[0]?.id || null);
                }
                setFeedback({ ok: true, message: page.props?.flash?.success || 'Database dihapus.' });
            },
            onError: (errs) => setDeleteError(Object.values(errs)[0] || 'Gagal menghapus database.'),
        });
    };

    const handleCreateDatabaseSubmit = (e) => {
        e.preventDefault();
        createForm.post('/database-connection/create-db', {
            onSuccess: (page) => {
                setShowCreateModal(false);
                createForm.reset('name');
                if (page.props?.profiles) {
                    setProfileList(page.props.profiles);
                }
            },
        });
    };

    const handleSaveServerSubmit = (e) => {
        e.preventDefault();
        serverForm.post('/database-connection', {
            onSuccess: (page) => {
                setShowServerModal(false);
                if (page.props?.profiles) {
                    setProfileList(page.props.profiles);
                }
            },
        });
    };

    return (
        <div className="flex h-screen w-screen flex-col overflow-hidden bg-[#f0f0f0] text-[12px] text-[#1f2937]">
            <Head title="Koneksi Database" />

            {/* Top Shell Header matching Form Login / Koneksi Background */}
            <div className="flex flex-col border-b border-[#b6c4d4] bg-gradient-to-b from-[#f8fbff] to-[#e4edf7]">
                <div className="relative flex h-7 items-center px-1.5">
                    <div className="flex h-6 w-10 items-center justify-center rounded border border-[#c79a4b] bg-gradient-to-b from-[#ffe29a] via-[#f7b94c] to-[#e2931e] shadow-sm">
                        <img src={BITMAPS.appIcon} alt="iPos 4" className="h-4 w-4 object-contain" />
                    </div>
                    <div className="pointer-events-none absolute inset-0 flex items-center justify-center text-[12px] text-[#334155]">
                        Koneksi Database - i P o s 4.0.9.0
                    </div>
                </div>
                <div className="flex items-end border-t border-[#d5e1ee] bg-[#edf3f9] px-1 pt-1">
                    <div className="rounded-t border border-b-0 border-[#b6c4d4] bg-white px-3 py-0.5 text-[11px] font-medium text-[#1e293b]">
                        Koneksi Database
                    </div>
                </div>
            </div>

            {/* Canvas with green Menu Utama wallpaper */}
            <div
                className="relative flex flex-1 items-center justify-center overflow-auto bg-cover bg-center p-4"
                style={{
                    backgroundImage: `url('${BITMAPS.bgMain}')`,
                    backgroundColor: '#679f28',
                }}
            >
                {/* Modal Window matching koneksi database/Form Koneksi Database.png */}
                <div className="w-[460px] max-w-full overflow-hidden rounded-[3px] border border-[#6b7280] bg-[#f0f0f0] shadow-[0_10px_30px_rgba(0,0,0,0.4)]">
                    {/* Title Bar */}
                    <div className="win-titlebar flex h-7 items-center justify-between px-2">
                        <div className="flex items-center gap-1.5">
                            <img src={BITMAPS.databaseSmall} alt="" className="h-4 w-4 object-contain" />
                            <span className="text-[12px] text-[#1e293b]">Koneksi Database</span>
                        </div>
                        <Link
                            href={isAuthenticated ? '/' : '/login'}
                            className="flex h-5 w-6 items-center justify-center rounded-[2px] text-[13px] font-semibold text-[#475569] hover:bg-[#e11d48] hover:text-white"
                            title="Tutup"
                        >
                            ×
                        </Link>
                    </div>

                    {/* Modal Body */}
                    <div className="space-y-4 p-4">
                        <h1 className="text-[14px] font-bold leading-snug text-[#111827]">
                            Ikuti tahap berikut ini untuk membuka atau membuat database baru :
                        </h1>

                        {/* Step 1 */}
                        <div className="space-y-1.5">
                            <div className="flex items-baseline gap-2">
                                <span className="text-[14px] font-bold">1.</span>
                                <span className="text-[12px]">Tentukan Server Database / Local database.</span>
                            </div>
                            <div className="flex items-center gap-2 pl-5">
                                <label htmlFor="host-select" className="w-[100px] text-right font-semibold">
                                    Pilih komputer :
                                </label>
                                <div className="flex flex-1 flex-col">
                                    <select
                                        id="host-select"
                                        value={hostInput}
                                        onChange={(e) => setHostInput(e.target.value)}
                                        className="win-input h-[24px] px-1.5 text-[12px]"
                                    >
                                        <option value="127.0.0.1">127.0.0.1</option>
                                        <option value="localhost">localhost</option>
                                    </select>
                                    <span className="mt-0.5 text-[11px] text-[#4b5563]">
                                        {hostInput} (Lokal komputer)
                                    </span>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => setShowServerModal(true)}
                                    title="Konfigurasi Server Database (MySQL / PostgreSQL)"
                                    className="win-btn flex h-[34px] w-[42px] items-center justify-center rounded-[2px]"
                                >
                                    <img src={BITMAPS.monitor} alt="Server" className="h-6 w-6 object-contain" />
                                </button>
                            </div>
                        </div>

                        {/* Step 2 */}
                        <div className="space-y-1.5">
                            <div className="flex items-baseline gap-2">
                                <span className="text-[14px] font-bold">2.</span>
                                <span className="text-[12px]">Pilih Cari database atau Buat database.</span>
                            </div>
                            <div className="flex flex-wrap items-center gap-2 pl-8">
                                <button
                                    type="button"
                                    onClick={handleScanLocal}
                                    disabled={scanning}
                                    className="win-btn flex h-[32px] min-w-[160px] items-center justify-center gap-2 rounded-[2px] px-3 font-semibold text-[#1e293b]"
                                >
                                    <img src={BITMAPS.databaseSearch} alt="" className="h-5 w-5 object-contain" />
                                    <span>{scanning ? 'Memindai...' : 'Cari Database'}</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => {
                                        createForm.setData('host', hostInput);
                                        setShowCreateModal(true);
                                    }}
                                    className="win-btn flex h-[32px] min-w-[170px] items-center justify-center gap-2 rounded-[2px] px-3 font-semibold text-[#1e293b]"
                                >
                                    <img src={BITMAPS.databaseNew} alt="" className="h-5 w-5 object-contain" />
                                    <span>Buat Database Baru</span>
                                </button>
                            </div>
                        </div>

                        {/* Step 3 */}
                        <div className="space-y-1.5">
                            <div className="flex items-baseline gap-2">
                                <span className="text-[14px] font-bold">3.</span>
                                <span className="text-[12px]">Pilih database dibawah ini :</span>
                            </div>
                            <div className="flex items-start gap-2 pl-5">
                                <label className="w-[100px] pt-1 text-right font-semibold">Database :</label>
                                <div className="win-input h-[108px] flex-1 overflow-y-auto bg-white p-1">
                                    {profileList.length === 0 ? (
                                        <div className="p-2 text-[11px] text-[#64748b]">Belum ada profil database.</div>
                                    ) : (
                                        profileList.map((profile) => {
                                            const active = profile.id === selectedId;
                                            return (
                                                <button
                                                    key={profile.id}
                                                    type="button"
                                                    onClick={() => setSelectedId(profile.id)}
                                                    onDoubleClick={handleSelectDatabase}
                                                    className={`flex w-full items-center justify-between rounded-[2px] px-2 py-1 text-left text-[11.5px] ${
                                                        active
                                                            ? 'bg-[#2563eb] text-white'
                                                            : 'text-[#1e293b] hover:bg-[#e8f2fc]'
                                                    }`}
                                                >
                                                    <span className="truncate font-medium">{profile.display_name}</span>
                                                    <span
                                                        className={`ml-2 shrink-0 text-[10px] uppercase ${
                                                            active ? 'text-white/90' : 'text-[#64748b]'
                                                        }`}
                                                    >
                                                        {profile.driver}
                                                    </span>
                                                </button>
                                            );
                                        })
                                    )}
                                </div>
                            </div>
                        </div>

                        {feedback && (
                            <div
                                className={`rounded-[2px] border px-2.5 py-1.5 text-[11.5px] ${
                                    feedback.ok
                                        ? 'border-[#86efac] bg-[#f0fdf4] text-[#166534]'
                                        : 'border-[#fca5a5] bg-[#fef2f2] text-[#991b1b]'
                                }`}
                            >
                                {feedback.message}
                            </div>
                        )}

                        {/* Footer Action Buttons */}
                        <div className="flex items-center justify-between pt-2">
                            <button
                                type="button"
                                onClick={() => handleTestSelected()}
                                disabled={testing}
                                className="win-btn flex h-[32px] items-center gap-2 rounded-[2px] px-3 text-[12px] text-[#1e293b]"
                            >
                                <img src={BITMAPS.tutorial} alt="" className="h-5 w-5 object-contain" />
                                <span>{testing ? 'Menguji...' : 'Test Koneksi'}</span>
                            </button>

                            <div className="flex items-center gap-2">
                                {canDelete && (
                                    <button
                                        type="button"
                                        disabled={!selectedProfile}
                                        onClick={() => { setDeleteName(''); setDeleteError(''); setShowDeleteModal(true); }}
                                        className="win-btn flex h-[32px] min-w-[90px] items-center justify-center gap-1.5 rounded-[2px] px-3 text-[12px] text-[#991b1b]"
                                    >
                                        <span>Hapus</span>
                                    </button>
                                )}
                                <button
                                    type="button"
                                    onClick={handleSelectDatabase}
                                    className="win-btn flex h-[32px] min-w-[90px] items-center justify-center gap-1.5 rounded-[2px] px-3 text-[12px] text-[#1e293b]"
                                >
                                    <img src={BITMAPS.check} alt="" className="h-4 w-4 object-contain" />
                                    <span>Pilih</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => {
                                        if (isAuthenticated) {
                                            router.visit('/');
                                        } else if (hasSelectedDb) {
                                            router.visit('/login');
                                        } else {
                                            setFeedback({
                                                ok: false,
                                                message: 'Silakan pilih database terlebih dahulu lalu klik tombol Pilih.',
                                            });
                                        }
                                    }}
                                    className="win-btn flex h-[32px] min-w-[90px] items-center justify-center gap-1.5 rounded-[2px] px-3 text-[12px] text-[#1e293b]"
                                >
                                    <img src={BITMAPS.shutdown} alt="" className="h-4 w-4 object-contain" />
                                    <span>Tutup</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <DesktopModal open={showDeleteModal} onClose={() => setShowDeleteModal(false)} title="Hapus Database" widthClass="w-[420px]">
                <form onSubmit={handleDeleteDatabase} className="space-y-2 p-3 text-[12px]">
                    <p className="font-semibold text-[#991b1b]">Database &quot;{selectedProfile?.name}&quot; beserta seluruh datanya akan dihapus permanen dan tidak dapat dikembalikan.</p>
                    <p>Ketik nama database untuk konfirmasi:</p>
                    <input className="win-input h-[24px] w-full px-1" value={deleteName} onChange={(e) => setDeleteName(e.target.value)} />
                    {deleteError && <div className="text-[11px] text-[#b91c1c]">{deleteError}</div>}
                    <div className="flex justify-end gap-2">
                        <button type="submit" disabled={deleteName !== selectedProfile?.name} className="win-btn h-[26px] rounded-[2px] px-4">Hapus</button>
                        <button type="button" onClick={() => setShowDeleteModal(false)} className="win-btn h-[26px] rounded-[2px] px-4">Batal</button>
                    </div>
                </form>
            </DesktopModal>

            {/* Bottom Status Bar */}
            <div className="flex h-6 items-center border-t border-[#c4ceda] bg-[#eef2f6] px-2.5 text-[11px] text-[#334155]">
                Database aktif: {activeConnection.name || 'dbkasir'} ({activeConnection.driver || 'sqlite'})
            </div>

            {/* Modal: Buat Database Baru */}
            <DesktopModal
                open={showCreateModal}
                onClose={() => setShowCreateModal(false)}
                title="Buat Database Baru"
                icon={BITMAPS.databaseNew}
                widthClass="w-[380px]"
            >
                <form onSubmit={handleCreateDatabaseSubmit} className="space-y-3 p-4">
                    <div className="space-y-1">
                        <label htmlFor="new-db-name" className="block font-medium text-[#1e293b]">
                            Nama Database Baru :
                        </label>
                        <input
                            id="new-db-name"
                            type="text"
                            value={createForm.data.name}
                            onChange={(e) => createForm.setData('name', e.target.value)}
                            placeholder="Contoh: toko_cabang1"
                            className="win-input h-[26px] w-full px-2 text-[12px]"
                            autoFocus
                        />
                        {createForm.errors.name && (
                            <p className="text-[11px] text-[#b91c1c]">{createForm.errors.name}</p>
                        )}
                    </div>

                    <div className="flex justify-end gap-2 pt-2">
                        <button
                            type="submit"
                            disabled={createForm.processing}
                            className="win-btn flex h-[28px] items-center gap-1.5 rounded-[2px] px-3"
                        >
                            <img src={BITMAPS.simpan} alt="" className="h-4 w-4 object-contain" />
                            <span>{createForm.processing ? 'Membuat...' : 'Buat'}</span>
                        </button>
                        <button
                            type="button"
                            onClick={() => setShowCreateModal(false)}
                            className="win-btn flex h-[28px] items-center gap-1.5 rounded-[2px] px-3"
                        >
                            <img src={BITMAPS.batal} alt="" className="h-4 w-4 object-contain" />
                            <span>Batal</span>
                        </button>
                    </div>
                </form>
            </DesktopModal>

            {/* Modal: Pengaturan Server Database Eksternal */}
            <DesktopModal
                open={showServerModal}
                onClose={() => setShowServerModal(false)}
                title="Konfigurasi Server Database"
                icon={BITMAPS.monitor}
                widthClass="w-[420px]"
            >
                <form onSubmit={handleSaveServerSubmit} className="space-y-2.5 p-4 text-[12px]">
                    <div className="grid grid-cols-3 items-center gap-2">
                        <label className="text-right">Nama Profil :</label>
                        <input
                            type="text"
                            value={serverForm.data.name}
                            onChange={(e) => serverForm.setData('name', e.target.value)}
                            placeholder="toko_mysql"
                            className="win-input col-span-2 h-[24px] px-2"
                        />
                    </div>
                    <div className="grid grid-cols-3 items-center gap-2">
                        <label className="text-right">Driver :</label>
                        <select
                            value={serverForm.data.driver}
                            onChange={(e) => serverForm.setData('driver', e.target.value)}
                            className="win-input col-span-2 h-[24px] px-1.5"
                        >
                            <option value="mysql">MySQL / MariaDB</option>
                            <option value="pgsql">PostgreSQL</option>
                            <option value="sqlite">SQLite</option>
                        </select>
                    </div>
                    <div className="grid grid-cols-3 items-center gap-2">
                        <label className="text-right">Host / Port :</label>
                        <div className="col-span-2 flex gap-1.5">
                            <input
                                type="text"
                                value={serverForm.data.host}
                                onChange={(e) => serverForm.setData('host', e.target.value)}
                                className="win-input h-[24px] flex-1 px-2"
                            />
                            <input
                                type="text"
                                value={serverForm.data.port}
                                onChange={(e) => serverForm.setData('port', e.target.value)}
                                className="win-input h-[24px] w-[70px] px-2"
                            />
                        </div>
                    </div>
                    <div className="grid grid-cols-3 items-center gap-2">
                        <label className="text-right">Database :</label>
                        <input
                            type="text"
                            value={serverForm.data.database}
                            onChange={(e) => serverForm.setData('database', e.target.value)}
                            className="win-input col-span-2 h-[24px] px-2"
                        />
                    </div>
                    <div className="grid grid-cols-3 items-center gap-2">
                        <label className="text-right">Username :</label>
                        <input
                            type="text"
                            value={serverForm.data.username}
                            onChange={(e) => serverForm.setData('username', e.target.value)}
                            className="win-input col-span-2 h-[24px] px-2"
                        />
                    </div>
                    <div className="grid grid-cols-3 items-center gap-2">
                        <label className="text-right">Password :</label>
                        <input
                            type="password"
                            value={serverForm.data.password}
                            onChange={(e) => serverForm.setData('password', e.target.value)}
                            className="win-input col-span-2 h-[24px] px-2"
                        />
                    </div>

                    {serverForm.errors.database && (
                        <p className="text-[11px] text-[#b91c1c]">{serverForm.errors.database}</p>
                    )}

                    <div className="flex justify-between pt-2">
                        <button
                            type="button"
                            onClick={() => handleTestSelected(serverForm.data)}
                            className="win-btn flex h-[28px] items-center gap-1.5 rounded-[2px] px-2.5"
                        >
                            <span>Test Koneksi</span>
                        </button>
                        <div className="flex gap-2">
                            <button
                                type="submit"
                                disabled={serverForm.processing}
                                className="win-btn flex h-[28px] items-center gap-1.5 rounded-[2px] px-3"
                            >
                                <img src={BITMAPS.simpan} alt="" className="h-4 w-4 object-contain" />
                                <span>Simpan</span>
                            </button>
                            <button
                                type="button"
                                onClick={() => setShowServerModal(false)}
                                className="win-btn flex h-[28px] items-center gap-1.5 rounded-[2px] px-3"
                            >
                                <img src={BITMAPS.batal} alt="" className="h-4 w-4 object-contain" />
                                <span>Batal</span>
                            </button>
                        </div>
                    </div>
                </form>
            </DesktopModal>
        </div>
    );
}

function getCookie(name) {
    const match = document.cookie.match(new RegExp(`(^| )${name}=([^;]+)`));
    return match ? decodeURIComponent(match[2]) : '';
}
