import { defineStore } from "pinia";
import api from "../api";

export const useCacheStore = defineStore("cache", {
    state: () => ({
        subjects: [],
        grades: Array.isArray(window.__ADITYA_INITIAL_GRADES) ? window.__ADITYA_INITIAL_GRADES : [],
        subjectsLoaded: false,
        gradesLoaded: Array.isArray(window.__ADITYA_INITIAL_GRADES),
        loading: false,
        // pendingReq: 0,
        // _interval: 0,
    }),

    actions: {
        async fetchAllMetadata() {
            // Only fetch if one of them isn't loaded yet
            if (this.subjectsLoaded && this.gradesLoaded) return;

            this.loading = true;

            try {
                // A slow or failed subjects request must not hold up the grades.
                const results = await Promise.allSettled([this.fetchSubjects(), this.fetchGrades()]);
                for (const result of results) {
                    if (result.status === 'rejected') console.error('Cache fetch failed', result.reason);
                }
            } catch (error) {
                console.error("Cache fetch failed", error);
            } finally {
                this.loading = false;
            }
        },

        // You can still keep individual fetchers if you only need one at a time
        async fetchSubjects() {
            if (this.subjectsLoaded) return;
            const { data } = await api.get("/subjects");
            this.subjects = data;
            this.subjectsLoaded = true;
        },

        async fetchGrades() {
            if (this.gradesLoaded) return;
            const { data } = await api.get("/grades");
            this.grades = data;
            this.gradesLoaded = true;
        },

        // async fetchPendingRequest() {
        //     try {
        //         const { data } = await api.get("/lesson-access/count");
        //         this.pendingReq = data.count;
        //     } catch {
        //         console.error("Failed to fetch pending requests");
        //     }
        // },

        // startPolling() {
        //     this.fetchPendingRequest();

        //     this._interval = setInterval(() => {
        //         this.fetchPendingRequest();
        //     }, 15000);
        // },

        // stopPolling() {
        //     clearInterval(this._interval);
        // },

        // decrementPending(count = 1) {
        //     this.pendingReq = Math.max(0, this.pendingReq - count);
        // },

        // setPending(count) {
        //     this.pendingReq = count;
        // },
    },
});
