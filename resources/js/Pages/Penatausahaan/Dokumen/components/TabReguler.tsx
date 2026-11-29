import DokumenBkuTab from './DokumenBkuTab';

interface Props {
    auth: any;
    penganggarans: { id: number; tahun_anggaran: string }[];
}

export default function TabReguler({ penganggarans }: Props) {
    return (
        <DokumenBkuTab
            variantKey="reguler"
            penganggarans={penganggarans}
            penganggaranFk="penganggaran_id"
            bkuFk="buku_kas_umum_id"
            apiRouteName="api.dokumen.data"
            storeRouteName="dokumen.store"
            destroyRouteName="dokumen.destroy"
        />
    );
}
