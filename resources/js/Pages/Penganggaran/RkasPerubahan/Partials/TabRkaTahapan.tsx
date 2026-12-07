import React, { Fragment } from 'react';
import { format } from 'date-fns';
import { id } from 'date-fns/locale';
import DocKopSuratHeader from '@/Components/DocKopSuratHeader';
import { getDisplayUraian } from '@/Utils/rkasUraian';


interface TabRkaTahapanProps {
    anggaran: any;
    tahapanData: any;
    showArkasUraian?: boolean;
    onPrint: (target: string) => void;
    onExportExcel: () => void;
}

export default function TabRkaTahapan({ anggaran, tahapanData, showArkasUraian = false, onPrint, onExportExcel }: TabRkaTahapanProps) {
    const formatCurrency = (amount: number) => {
        return new Intl.NumberFormat('id-ID').format(amount);
    };

    const formatDateSafe = (dateStr: string | undefined, formatStr: string = 'dd/MM/yyyy') => {
        if (!dateStr) return '-';
        try {
            const datePart = dateStr.split(/[ T]/)[0];
            const [y, m, d] = datePart.split('-').map(Number);
            if (y && m && d) {
                return format(new Date(y, m - 1, d), formatStr, { locale: id });
            }
            return '-';
        } catch (e) {
            return '-';
        }
    };

    let totalBertambah = 0;
    let totalBerkurang = 0;

    Object.values(tahapanData || {}).forEach((prog: any) => {
        Object.values(prog.sub_programs || {}).forEach((sub: any) => {
            Object.values(sub.uraian_programs || {}).forEach((uraian: any) => {
                (uraian.items || []).forEach((item: any) => {
                    totalBertambah += Math.max(0, item.jumlah - (item.jumlah_murni || 0));
                    totalBerkurang += Math.max(0, (item.jumlah_murni || 0) - item.jumlah);
                });
            });
        });
    });

    return (
                            <div className="space-y-4">
                                {/* Action Button */}
                                <div className="flex flex-wrap items-center justify-end gap-2">
                                    <a
                                        href={route('rkas-perubahan.export-tahapan-excel', showArkasUraian ? { id: anggaran.id, uraian_mode: 'arkas' } : anggaran.id)}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="inline-flex items-center gap-2 rounded-2xl border border-emerald-200/80 bg-emerald-50 px-4 py-2.5 text-[11.5px] font-bold text-emerald-700 shadow-pill transition-all duration-200 hover:-translate-y-0.5 hover:border-emerald-300 hover:bg-emerald-100 dark:border-emerald-400/20 dark:bg-emerald-500/10 dark:text-emerald-300 dark:hover:bg-emerald-500/15">
                                        <svg className="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                        </svg>
                                        Export Excel
                                    </a>
                                    <button
                                        onClick={() => {
                                            onPrint('tahapan');
                                        }}
                                        className="inline-flex items-center gap-2 rounded-2xl bg-lime-400 px-4 py-2.5 text-[11.5px] font-extrabold text-slate-950 shadow-lime transition-all duration-200 hover:-translate-y-0.5 hover:bg-lime-300">
                                        <svg className="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                        </svg>
                                        Pengaturan Cetak
                                    </button>
                                </div>

                                <div className="bg-white dark:bg-[#15131F] p-8 border border-slate-200 dark:border-white/10 shadow-sm rounded-lg print:border-none print:shadow-none">
                                    <DocKopSuratHeader docKey="rkas_perubahan_rka_tahapan" sekolah={anggaran?.sekolah} />
                                    {/* Report Header */}
                                    <div className="text-center mb-8">
                                        <h2 className="text-lg font-bold uppercase tracking-wider text-slate-900 dark:text-slate-100">KERTAS KERJA RKAS PERUBAHAN PER TAHAP</h2>
                                        <h3 className="text-md font-medium uppercase text-slate-600 dark:text-slate-400 mt-1">TAHUN ANGGARAN : {anggaran.tahun_anggaran}</h3>
                                    </div>

                                    {/* School Info */}
                                    <div className="mb-6 grid grid-cols-[150px_10px_1fr] gap-1 text-sm">
                                        <div className="text-slate-600 dark:text-slate-400">NPSN</div>
                                        <div>:</div>
                                        <div className="font-medium text-slate-900 dark:text-slate-100">{anggaran.sekolah?.npsn || '-'}</div>

                                        <div className="text-slate-600 dark:text-slate-400">Nama Sekolah</div>
                                        <div>:</div>
                                        <div className="font-medium text-slate-900 dark:text-slate-100">{anggaran.sekolah?.nama_sekolah || '-'}</div>

                                        <div className="text-slate-600 dark:text-slate-400">Alamat</div>
                                        <div>:</div>
                                        <div className="font-medium text-slate-900 dark:text-slate-100">{anggaran.sekolah?.alamat || '-'}</div>

                                        <div className="text-slate-600 dark:text-slate-400">Kabupaten</div>
                                        <div>:</div>
                                        <div className="font-medium text-slate-900 dark:text-slate-100">{anggaran.sekolah?.kabupaten_kota || '-'}</div>

                                        <div className="text-slate-600 dark:text-slate-400">Provinsi</div>
                                        <div>:</div>
                                        <div className="font-medium text-slate-900 dark:text-slate-100">{anggaran.sekolah?.provinsi || '-'}</div>

                                        <div className="text-slate-600 dark:text-slate-400">Tahap</div>
                                        <div>:</div>
                                        <div className="font-medium text-slate-900 dark:text-slate-100">I dan II</div>
                                    </div>

                                    <div className="space-y-6">
                                        {/* A. PENERIMAAN */}
                                        <div>
                                            <h4 className="text-sm font-bold text-slate-900 dark:text-white uppercase mb-1">A. Penerimaan</h4>
                                            <div className="text-sm italic mb-1 text-slate-600">Sumber Dana :</div>
                                            <div className="border border-slate-900 dark:border-white/20">
                                                <table className="min-w-full text-sm">
                                                    <thead className="bg-slate-100 dark:bg-white/[0.06] border-b border-slate-900 dark:border-white/20">
                                                        <tr>
                                                            <th className="px-4 py-2 text-center font-bold text-slate-900 dark:text-slate-100 border-r border-slate-900 dark:border-white/20 w-32">No Kode</th>
                                                            <th className="px-4 py-2 text-center font-bold text-slate-900 dark:text-slate-100 border-r border-slate-900 dark:border-white/20">Penerimaan</th>
                                                            <th className="px-4 py-2 text-right font-bold text-slate-900 dark:text-slate-100 w-48">Jumlah</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody className="divide-y divide-slate-900 dark:divide-slate-600 bg-white dark:bg-[#15131F]">
                                                        <tr>
                                                            <td className="px-4 py-2 border-r border-slate-900 dark:border-white/20 font-medium">4.3.1.01.</td>
                                                            <td className="px-4 py-2 border-r border-slate-900 dark:border-white/20">{anggaran.sumber_dana || 'BOS Reguler'}</td>
                                                            <td className="px-4 py-2 text-right font-medium">Rp. {formatCurrency(anggaran.pagu_anggaran)}</td>
                                                        </tr>
                                                        <tr className="bg-slate-200 dark:bg-white/5 font-bold border-t border-slate-900 dark:border-white/20">
                                                            <td colSpan={2} className="px-4 py-2 border-r border-slate-900 dark:border-white/20">Total Penerimaan</td>
                                                            <td className="px-4 py-2 text-right">Rp. {formatCurrency(anggaran.pagu_anggaran)}</td>
                                                        </tr>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>

                                        {/* B. BELANJA */}
                                        <div>
                                            <h4 className="text-sm font-bold text-slate-900 dark:text-white uppercase mb-1">B. Belanja</h4>
                                            <div className="border border-slate-900 dark:border-white/20 overflow-x-auto">
                                                <table className="min-w-full text-sm divide-y divide-slate-900 dark:divide-slate-600">
                                                    <thead className="bg-slate-100 dark:bg-white/[0.06] border-b border-slate-900 dark:border-white/20">
                                                        <tr className="divide-x divide-slate-900 dark:divide-slate-600">
                                                            <th rowSpan={3} className="px-1 py-2 text-center font-bold text-slate-900 dark:text-slate-100 w-8 align-middle">No.</th>
                                                            <th rowSpan={3} className="px-2 py-2 text-center font-bold text-slate-900 dark:text-slate-100 w-24 align-middle">Kode Rekening</th>
                                                            <th rowSpan={3} className="px-1 py-2 text-center font-bold text-slate-900 dark:text-slate-100 w-16 align-middle">Kode Program</th>
                                                            <th rowSpan={3} className="px-2 py-2 text-center font-bold text-slate-900 dark:text-slate-100 align-middle">Uraian</th>

                                                            <th colSpan={4} className="px-1 py-2 text-center font-bold text-slate-900 dark:text-slate-100 border-b border-slate-900 dark:border-white/20">Rincian Perhitungan Sebelum Perubahan</th>
                                                            <th colSpan={4} className="px-1 py-2 text-center font-bold text-slate-900 dark:text-slate-100 border-b border-slate-900 dark:border-white/20">Rincian Perhitungan Sesudah Perubahan</th>
                                                            <th colSpan={2} className="px-1 py-2 text-center font-bold text-slate-900 dark:text-slate-100 border-b border-slate-900 dark:border-white/20">Perubahan</th>
                                                            <th colSpan={2} className="px-1 py-2 text-center font-bold text-slate-900 dark:text-slate-100 border-b border-slate-900 dark:border-white/20">Tahap</th>
                                                        </tr>
                                                        <tr className="divide-x divide-slate-900 dark:divide-slate-600">
                                                            <th colSpan={4} className="px-1 py-2 text-center font-bold text-slate-900 dark:text-slate-100 border-b border-slate-900 dark:border-white/20">Sebelum Perubahan</th>
                                                            <th colSpan={4} className="px-1 py-2 text-center font-bold text-slate-900 dark:text-slate-100 border-b border-slate-900 dark:border-white/20">Sesudah Perubahan</th>

                                                            <th rowSpan={2} className="px-2 py-2 text-center font-bold text-slate-900 dark:text-slate-100 w-20 align-middle">Bertambah</th>
                                                            <th rowSpan={2} className="px-2 py-2 text-center font-bold text-slate-900 dark:text-slate-100 w-20 align-middle">Berkurang</th>
                                                            <th rowSpan={2} className="px-1 py-1 text-center font-bold text-slate-900 dark:text-slate-100 align-middle w-16">Tahap 1</th>
                                                            <th rowSpan={2} className="px-1 py-1 text-center font-bold text-slate-900 dark:text-slate-100 align-middle w-16">Tahap 2</th>
                                                        </tr>
                                                        <tr className="divide-x divide-slate-900 dark:divide-slate-600">
                                                            <th className="px-1 py-1 text-center font-bold text-[10px]">Volume</th>
                                                            <th className="px-1 py-1 text-center font-bold text-[10px]">Satuan</th>
                                                            <th className="px-1 py-1 text-center font-bold text-[10px]">Tarif</th>
                                                            <th className="px-1 py-1 text-center font-bold text-[10px]">Jumlah</th>

                                                            <th className="px-1 py-1 text-center font-bold text-[10px]">Volume</th>
                                                            <th className="px-1 py-1 text-center font-bold text-[10px]">Satuan</th>
                                                            <th className="px-1 py-1 text-center font-bold text-[10px]">Tarif</th>
                                                            <th className="px-1 py-1 text-center font-bold text-[10px]">Jumlah</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody className="divide-y divide-slate-900 dark:divide-slate-600">
                                                        {tahapanData && Object.entries(tahapanData).map(([progCode, program]: [string, any], pIndex) => (
                                                            <Fragment key={`prog-fragment-${pIndex}`}>
                                                                {/* 1. Program Row (Orange) */}
                                                                <tr className="bg-orange-200 dark:bg-orange-900/50 divide-x divide-slate-900 dark:divide-slate-600">
                                                                    <td className="px-2 py-2 text-center font-medium text-slate-900 dark:text-slate-100 align-middle">{pIndex + 1}</td>
                                                                    <td className="px-2 py-2"></td>
                                                                    <td className="px-2 py-2 text-center font-medium text-slate-900 dark:text-slate-100 align-middle">{progCode}</td>
                                                                    <td className="px-2 py-2 font-bold text-slate-900 dark:text-slate-100">{program.uraian}</td>

                                                                    {/* Sebelum */}
                                                                    <td className="px-1 py-2 text-center">-</td>
                                                                    <td className="px-1 py-2 text-center">-</td>
                                                                    <td className="px-1 py-2 text-center">-</td>
                                                                    <td className="px-1 py-2 text-right font-medium">{formatCurrency(program.jumlah_murni || 0)}</td>

                                                                    {/* Sesudah */}
                                                                    <td className="px-1 py-2 text-center">-</td>
                                                                    <td className="px-1 py-2 text-center">-</td>
                                                                    <td className="px-1 py-2 text-center">-</td>
                                                                    <td className="px-1 py-2 text-right font-bold text-slate-900 dark:text-slate-100">{formatCurrency(program.jumlah)}</td>

                                                                    {/* Diff */}
                                                                    <td className="px-1 py-2 text-right">{program.jumlah > (program.jumlah_murni || 0) ? formatCurrency(program.jumlah - (program.jumlah_murni || 0)) : '-'}</td>
                                                                    <td className="px-1 py-2 text-right">{(program.jumlah_murni || 0) > program.jumlah ? formatCurrency((program.jumlah_murni || 0) - program.jumlah) : '-'}</td>

                                                                    <td className="px-1 py-2 text-right font-medium text-slate-900 dark:text-slate-100">
                                                                        {formatCurrency(program.tahap1)}
                                                                    </td>
                                                                    <td className="px-1 py-2 text-right font-medium text-slate-900 dark:text-slate-100">
                                                                        {formatCurrency(program.tahap2)}
                                                                    </td>
                                                                </tr>

                                                                {program.sub_programs && Object.entries(program.sub_programs).map(([subCode, subProgram]: [string, any], sIndex) => (
                                                                    <Fragment key={`sub-fragment-${pIndex}-${sIndex}`}>
                                                                        {/* 2. Sub-Program Row (Green) */}
                                                                        <tr className="bg-green-200 dark:bg-green-900/50 divide-x divide-slate-900 dark:divide-slate-600">
                                                                            <td className="px-2 py-2 text-center font-medium text-slate-900 dark:text-slate-100 align-middle">{pIndex + 1}.{sIndex + 1}</td>
                                                                            <td className="px-2 py-2"></td>
                                                                            <td className="px-2 py-2 text-center font-medium text-slate-900 dark:text-slate-100 align-middle">{subCode}</td>
                                                                            <td className="px-2 py-2 font-bold text-slate-900 dark:text-slate-100">{subProgram.uraian}</td>

                                                                            {/* Sebelum */}
                                                                            <td className="px-1 py-2 text-center">-</td>
                                                                            <td className="px-1 py-2 text-center">-</td>
                                                                            <td className="px-1 py-2 text-center">-</td>
                                                                            <td className="px-1 py-2 text-right font-medium">{formatCurrency(subProgram.jumlah_murni || 0)}</td>

                                                                            {/* Sesudah */}
                                                                            <td className="px-1 py-2 text-center">-</td>
                                                                            <td className="px-1 py-2 text-center">-</td>
                                                                            <td className="px-1 py-2 text-center">-</td>
                                                                            <td className="px-1 py-2 text-right font-bold text-slate-900 dark:text-slate-100">{formatCurrency(subProgram.jumlah)}</td>

                                                                            {/* Diff */}
                                                                            <td className="px-1 py-2 text-right">{subProgram.jumlah > (subProgram.jumlah_murni || 0) ? formatCurrency(subProgram.jumlah - (subProgram.jumlah_murni || 0)) : '-'}</td>
                                                                            <td className="px-1 py-2 text-right">{(subProgram.jumlah_murni || 0) > subProgram.jumlah ? formatCurrency((subProgram.jumlah_murni || 0) - subProgram.jumlah) : '-'}</td>

                                                                            <td className="px-1 py-2 text-right font-medium text-slate-900 dark:text-slate-100">
                                                                                {formatCurrency(subProgram.tahap1)}
                                                                            </td>
                                                                            <td className="px-1 py-2 text-right font-medium text-slate-900 dark:text-slate-100">
                                                                                {formatCurrency(subProgram.tahap2)}
                                                                            </td>
                                                                        </tr>

                                                                        {subProgram.uraian_programs && Object.entries(subProgram.uraian_programs).map(([urCode, urProgram]: [string, any], uIndex) => (
                                                                            <Fragment key={`ur-fragment-${pIndex}-${sIndex}-${uIndex}`}>
                                                                                {/* 3. Uraian Program Row (Teal) */}
                                                                                <tr className="bg-teal-200 dark:bg-teal-900/50 divide-x divide-slate-900 dark:divide-slate-600">
                                                                                    <td className="px-2 py-2 text-center font-medium text-slate-900 dark:text-slate-100 align-middle">{pIndex + 1}.{sIndex + 1}.{uIndex + 1}</td>
                                                                                    <td className="px-2 py-2"></td>
                                                                                    <td className="px-2 py-2 text-center font-medium text-slate-900 dark:text-slate-100 align-middle">{urCode}</td>
                                                                                    <td className="px-2 py-2 font-medium text-slate-900 dark:text-slate-100">{urProgram.uraian}</td>

                                                                                    {/* Sebelum */}
                                                                                    <td className="px-1 py-2 text-center">-</td>
                                                                                    <td className="px-1 py-2 text-center">-</td>
                                                                                    <td className="px-1 py-2 text-center">-</td>
                                                                                    <td className="px-1 py-2 text-right font-medium">{formatCurrency(urProgram.jumlah_murni || 0)}</td>

                                                                                    {/* Sesudah */}
                                                                                    <td className="px-1 py-2 text-center">-</td>
                                                                                    <td className="px-1 py-2 text-center">-</td>
                                                                                    <td className="px-1 py-2 text-center">-</td>
                                                                                    <td className="px-1 py-2 text-right font-bold text-slate-900 dark:text-slate-100">{formatCurrency(urProgram.jumlah)}</td>

                                                                                    {/* Diff */}
                                                                                    <td className="px-1 py-2 text-right">{urProgram.jumlah > (urProgram.jumlah_murni || 0) ? formatCurrency(urProgram.jumlah - (urProgram.jumlah_murni || 0)) : '-'}</td>
                                                                                    <td className="px-1 py-2 text-right">{(urProgram.jumlah_murni || 0) > urProgram.jumlah ? formatCurrency((urProgram.jumlah_murni || 0) - urProgram.jumlah) : '-'}</td>

                                                                                    <td className="px-1 py-2 text-right font-medium text-slate-900 dark:text-slate-100">
                                                                                        {formatCurrency(urProgram.tahap1)}
                                                                                    </td>
                                                                                    <td className="px-1 py-2 text-right font-medium text-slate-900 dark:text-slate-100">
                                                                                        {formatCurrency(urProgram.tahap2)}
                                                                                    </td>
                                                                                </tr>

                                                                                {/* 4. Items Rows (White) */}
                                                                                {urProgram.items && urProgram.items.map((item: any, iIndex: number) => (
                                                                                    <tr key={`item-${pIndex}-${sIndex}-${uIndex}-${iIndex}`} className="bg-white dark:bg-[#15131F] hover:bg-lime-100/40 dark:hover:bg-white/5 divide-x divide-slate-900 dark:divide-slate-600">
                                                                                        <td className="px-2 py-2 text-center text-slate-600 dark:text-slate-400 align-middle"></td>
                                                                                        <td className="px-2 py-2 text-sm text-slate-800 dark:text-slate-200 align-middle">{item.kode_rekening}</td>
                                                                                        <td className="px-2 py-2 text-center text-sm text-slate-800 dark:text-slate-200 align-middle">{item.program_code}</td>
                                                                                        <td className="px-4 py-2 text-sm text-slate-800 dark:text-slate-200">{getDisplayUraian(item, showArkasUraian)}</td>

                                                                                        {/* Sebelum */}
                                                                                        <td className="px-1 py-2 text-center text-sm text-slate-600 dark:text-slate-400">{(item.volume_murni || 0) > 0 ? item.volume_murni : '-'}</td>
                                                                                        <td className="px-1 py-2 text-center text-sm text-slate-600 dark:text-slate-400">{(item.volume_murni || 0) > 0 ? item.satuan : '-'}</td>
                                                                                        <td className="px-1 py-2 text-right text-sm text-slate-600 dark:text-slate-400">{(item.volume_murni || 0) > 0 ? formatCurrency(item.tarif) : '-'}</td>
                                                                                        <td className="px-1 py-2 text-right text-sm text-slate-600 dark:text-slate-400">{(item.jumlah_murni || 0) > 0 ? formatCurrency(item.jumlah_murni) : '-'}</td>

                                                                                        {/* Sesudah */}
                                                                                        <td className="px-1 py-2 text-center text-sm text-slate-600 dark:text-slate-400">{(item.volume || 0) > 0 ? item.volume : '-'}</td>
                                                                                        <td className="px-1 py-2 text-center text-sm text-slate-600 dark:text-slate-400">{(item.volume || 0) > 0 ? item.satuan : '-'}</td>
                                                                                        <td className="px-1 py-2 text-right text-sm text-slate-600 dark:text-slate-400">{(item.volume || 0) > 0 ? formatCurrency(item.tarif) : '-'}</td>
                                                                                        <td className="px-1 py-2 text-right font-medium text-slate-900 dark:text-slate-100">{(item.jumlah || 0) > 0 ? formatCurrency(item.jumlah) : '-'}</td>

                                                                                        {/* Diff */}
                                                                                        <td className="px-1 py-2 text-right text-sm text-slate-600 dark:text-slate-400">
                                                                                            {item.jumlah > (item.jumlah_murni || 0) ? formatCurrency(item.jumlah - (item.jumlah_murni || 0)) : '-'}
                                                                                        </td>
                                                                                        <td className="px-1 py-2 text-right text-sm text-slate-600 dark:text-slate-400">
                                                                                            {(item.jumlah_murni || 0) > item.jumlah ? formatCurrency((item.jumlah_murni || 0) - item.jumlah) : '-'}
                                                                                        </td>

                                                                                        <td className="px-1 py-2 text-right text-sm text-slate-600 dark:text-slate-400">{item.tahap1 > 0 ? formatCurrency(item.tahap1) : '0'}</td>
                                                                                        <td className="px-1 py-2 text-right text-sm text-slate-600 dark:text-slate-400">{item.tahap2 > 0 ? formatCurrency(item.tahap2) : '0'}</td>
                                                                                    </tr>
                                                                                ))}
                                                                            </Fragment>
                                                                        ))}
                                                                    </Fragment>
                                                                ))}
                                                            </Fragment>
                                                        ))}
                                                        {/* Footer for total */}
                                                        <tr className="bg-slate-200 dark:bg-white/[0.06] font-bold border-t-2 border-slate-900 dark:border-white/25 divide-x divide-slate-900 dark:divide-slate-600">
                                                            <td colSpan={7} className="px-4 py-2 text-center uppercase">Jumlah Total</td>
                                                            <td className="px-2 py-2 text-right">
                                                                {formatCurrency(Object.values(tahapanData || {}).reduce((acc: number, prog: any) => acc + (prog.jumlah_murni || 0), 0))}
                                                            </td>
                                                            <td colSpan={3}></td>
                                                            <td className="px-2 py-2 text-right">
                                                                {formatCurrency(Object.values(tahapanData || {}).reduce((acc: number, prog: any) => acc + prog.jumlah, 0))}
                                                            </td>
                                                            <td className="px-2 py-2 text-right">
                                                                {formatCurrency(totalBertambah)}
                                                            </td>
                                                            <td className="px-2 py-2 text-right">
                                                                {formatCurrency(totalBerkurang)}
                                                            </td>
                                                            <td className="px-2 py-2 text-right">
                                                                {formatCurrency(Object.values(tahapanData || {}).reduce((acc: number, prog: any) => acc + prog.tahap1, 0))}
                                                            </td>
                                                            <td className="px-2 py-2 text-right">
                                                                {formatCurrency(Object.values(tahapanData || {}).reduce((acc: number, prog: any) => acc + prog.tahap2, 0))}
                                                            </td>
                                                        </tr>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>

                                        {/* Footer Signatures */}
                                        <div className="mt-12 flex justify-between text-sm text-slate-900 dark:text-slate-100 px-8">
                                            <div className="text-center mt-8">
                                                <p className="mb-20">Komite Sekolah,</p>
                                                <p className="font-bold underline uppercase">{anggaran.komite || '-'}</p>
                                            </div>

                                            <div className="text-center">
                                                <p className="mb-1">Mengetahui,</p>
                                                <p className="mb-20">Kepala Sekolah,</p>
                                                <p className="font-bold underline uppercase">{anggaran.kepala_sekolah || '-'}</p>
                                                <p>{anggaran.jenis_nip_kepala_sekolah || 'NIP'}. {anggaran.nip_kepala_sekolah || '-'}</p>
                                            </div>

                                            <div className="text-center">
                                                <p className="mb-1">Kec. {anggaran.sekolah?.kecamatan || '...'}, {formatDateSafe(anggaran.tanggal_perubahan, 'd MMMM yyyy')}</p>
                                                <p className="mb-20">Bendahara,</p>
                                                <p className="font-bold underline uppercase">{anggaran.bendahara || '-'}</p>
                                                <p>{anggaran.jenis_nip_bendahara || 'NIP'}. {anggaran.nip_bendahara || '-'}</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
    );
}
