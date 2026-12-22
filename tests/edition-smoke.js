"use strict";
// Exercise the composer's source ordering and override rules without a WordPress install.
const assert = require("node:assert/strict");
global.window = {wp:{blocks:{}, i18n:{}, escapeHtml:{}}};
require("../assets/js/edition.js");
const {applyFrames, includedMedia, sequence} = window.RefreshEdition;
const photo = n => ({url:"https://example.org/" + n + ".jpg"});
const plan = {
	parts:[{id:"p3",type:"paragraph"}, {id:"p4",type:"quote"}],
	frames:{
		p4:{layout:"portrait",photo:photo(1)},
		p3:{layout:"backdrop",photo:photo(2),dissolve:photo(3)},
		cover:{layout:"backdrop",photo:photo(1)},
		invented:{photo:photo(99)}
	}
};
const settings = applyFrames(plan,{treatment:"cinematic"});
const active = edits => includedMedia({...settings,...edits},plan.parts).map(p=>p.url);
const urls = (...nums) => nums.map(n=>photo(n).url);
assert.deepEqual(sequence(settings,plan.parts).map(row=>row.id),["cover","p3","p4"]);
assert.deepEqual(active(),urls(1,2,3));
assert.deepEqual(active({treatment:"paper"}),urls(1,2));
assert.deepEqual(active({layouts:{p3:"plate"}}),urls(1,2));
assert.deepEqual(active({photos:{stale:photo(5),p4:photo(1)}}),urls(1));
const edits = applyFrames(plan,{treatment:"cinematic",cover:null,photos:{p3:null,p4:photo(9)}});
assert.deepEqual(includedMedia(edits,plan.parts).map(p=>p.url),urls(9));
assert(!edits.photos.invented);
console.log("Photo order, callback, override and hidden image checks passed.");
